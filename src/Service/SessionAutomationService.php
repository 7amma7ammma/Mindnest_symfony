<?php

namespace App\Service;

use App\Entity\TherapySession;
use Doctrine\ORM\EntityManagerInterface;

class SessionAutomationService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly PushNotificationService $pushNotifier,
        private readonly EmailNotificationService $emailNotifier,
    ) {}

    /**
     * @return array{status: string, both_joined: bool}
     */
    public function handleParticipantJoined(TherapySession $session, string $role): array
    {
        $now = new \DateTime();

        if ($role === 'THERAPIST') {
            if (!$session->hasTherapistJoined()) {
                $session->setTherapistJoinedAt($now);
            }
        } elseif (!$session->hasPatientJoined()) {
            $session->setPatientJoinedAt($now);
        }

        $statusChanged = false;

        if (!$session->hasCallBeenStarted()) {
            $session->setCallStartedAt($now);
        }

        if ($session->getSessionStatus() === 'Scheduled' && $session->haveBothJoined()) {
            $session->setSessionStatus('Completed');
            $statusChanged = true;
        }

        $this->entityManager->flush();

        if ($statusChanged) {
            $this->pushNotifier->sendSessionCompletedNotification($session);
        }

        return [
            'status' => $session->getSessionStatus(),
            'both_joined' => $session->haveBothJoined(),
        ];
    }

    public function autoCancelMissedSession(TherapySession $session): bool
    {
        if (
            $session->getSessionStatus() !== 'Scheduled'
            || $session->haveBothJoined()
            || !$session->isWindowExpired()
        ) {
            return false;
        }

        $session->setSessionStatus('Missed');
        $session->setCancelReason('no_show');
        $session->setCancelReasonCustom('Automatically missed: the session window ended without both participants joining.');

        $this->entityManager->flush();

        $this->emailNotifier->sendSessionCancelled($session);
        $this->pushNotifier->sendAutoCancelledNotification($session);

        return true;
    }
}
