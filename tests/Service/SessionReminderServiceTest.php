<?php

namespace App\Tests\Service;

use App\Entity\TherapySession;
use App\Repository\TherapySessionRepository;
use App\Service\EmailNotificationService;
use App\Service\PushNotificationService;
use App\Service\SessionReminderService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

final class SessionReminderServiceTest extends TestCase
{
    public function testSendNowMarksReminderSentAndFlushesWhenEmailSucceeds(): void
    {
        $repository = $this->createMock(TherapySessionRepository::class);
        $pushNotifier = $this->createMock(PushNotificationService::class);
        $emailNotifier = $this->createMock(EmailNotificationService::class);
        $entityManager = $this->createMock(EntityManagerInterface::class);

        $pushNotifier
            ->expects(self::once())
            ->method('sendSessionReminder');

        $emailNotifier
            ->expects(self::once())
            ->method('sendSessionReminderWithQr')
            ->willReturn(true);

        $entityManager
            ->expects(self::once())
            ->method('flush');

        $service = new SessionReminderService($repository, $pushNotifier, $emailNotifier, $entityManager);
        $session = new TherapySession();

        $result = $service->sendNow($session);

        self::assertTrue($result);
        self::assertTrue($session->isReminderSent());
    }
}
