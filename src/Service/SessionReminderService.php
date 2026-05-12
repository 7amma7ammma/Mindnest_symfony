<?php

namespace App\Service;

use App\Repository\TherapySessionRepository;
use Doctrine\ORM\EntityManagerInterface;
use App\Entity\TherapySession;

class SessionReminderService
{
    private const WINDOW_START_MINUTES = 28;
    private const WINDOW_END_MINUTES = 32;
    private const SESSION_TIMEZONE = 'Africa/Tunis';

    public function __construct(
        private readonly TherapySessionRepository $sessions,
        private readonly PushNotificationService $pushNotifier,
        private readonly EmailNotificationService $emailNotifier,
        private readonly EntityManagerInterface $entityManager,
    ) {}

    public function sendDueReminders(): int
    {
        $tz = new \DateTimeZone(self::SESSION_TIMEZONE);
        $now = new \DateTimeImmutable('now', $tz);
        $windowStart = $now->modify('+' . self::WINDOW_START_MINUTES . ' minutes');
        $windowEnd = $now->modify('+' . self::WINDOW_END_MINUTES . ' minutes');

        $sent = 0;
        foreach ($this->sessions->findScheduledInWindow($windowStart, $windowEnd) as $session) {
            if ($session->isReminderSent()) {
                continue;
            }

            $this->pushNotifier->sendSessionReminder($session);
            if ($this->emailNotifier->sendSessionReminderWithQr($session)) {
                $session->setReminderSent(true);
                ++$sent;
            }
        }

        if ($sent > 0) {
            $this->entityManager->flush();
        }

        return $sent;
    }

    public function sendNow(TherapySession $session): bool
    {
        $this->pushNotifier->sendSessionReminder($session);
        $emailSent = $this->emailNotifier->sendSessionReminderWithQr($session);

        if ($emailSent) {
            $session->setReminderSent(true);
            $this->entityManager->flush();
        }

        return $emailSent;
    }
}
