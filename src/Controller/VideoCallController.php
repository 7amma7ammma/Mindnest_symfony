<?php

namespace App\Controller;

use App\Entity\TherapySession;
use App\Repository\TherapySessionRepository;
use App\Service\SessionAutomationService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/video-call')]
class VideoCallController extends AbstractController
{
    private const SESSION_TIMEZONE = 'Africa/Tunis';

    public function __construct(
        private readonly TherapySessionRepository $sessionRepository,
        private readonly SessionAutomationService $sessionAutomation,
    ) {}

    #[Route('/{id}/start', name: 'video_call_start', methods: ['POST'])]
    public function start(int $id, Request $request): JsonResponse
    {
        $session = $this->sessionRepository->find($id);

        if ($session === null) {
            return $this->json(['ok' => false, 'error' => 'Session not found.'], Response::HTTP_NOT_FOUND);
        }

        $userId = (int) $request->getSession()->get('user_id');
        $role = (string) $request->getSession()->get('user_role', '');

        if (!$this->isParticipant($session, $userId, $role)) {
            return $this->json(
                ['ok' => false, 'error' => 'You are not a participant of this session.'],
                Response::HTTP_FORBIDDEN
            );
        }

        if ($session->getSessionStatus() !== 'Scheduled') {
            return $this->json([
                'ok' => true,
                'status' => $session->getSessionStatus(),
                'patient_joined' => $session->hasPatientJoined(),
                'therapist_joined' => $session->hasTherapistJoined(),
                'both_joined' => $session->haveBothJoined(),
            ]);
        }

        $sessionDate = $session->getSessionDate();
        if ($sessionDate === null) {
            return $this->json(['ok' => false, 'error' => 'Session has no date.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $start = $this->dateInSessionTimezone($sessionDate);
        if ($start === null) {
            return $this->json(['ok' => false, 'error' => 'Session has no date.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $nowTs = (new \DateTimeImmutable('now', new \DateTimeZone(self::SESSION_TIMEZONE)))->getTimestamp();
        $startTs = $start->getTimestamp();
        $endTs = $startTs + ($session->getDurationMinutes() * 60);

        if ($nowTs < $startTs) {
            $minsLeft = (int) ceil(($startTs - $nowTs) / 60);

            return $this->json([
                'ok' => false,
                'error' => sprintf('Session has not started yet. Starts in %d minute(s).', $minsLeft),
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if ($nowTs > $endTs) {
            return $this->json([
                'ok' => false,
                'error' => 'The session time window has passed.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $result = $this->sessionAutomation->handleParticipantJoined($session, $role);

        return $this->json([
            'ok' => true,
            'status' => $result['status'],
            'patient_joined' => $session->hasPatientJoined(),
            'therapist_joined' => $session->hasTherapistJoined(),
            'both_joined' => $result['both_joined'],
        ]);
    }

    private function isParticipant(TherapySession $session, int $userId, string $role): bool
    {
        if ($role === 'ADMIN') {
            return true;
        }

        if ($role === 'THERAPIST') {
            return $session->getPsychologist()?->getId() === $userId;
        }

        return $session->getPatient()?->getId() === $userId;
    }

    private function dateInSessionTimezone(\DateTimeInterface $date): ?\DateTimeImmutable
    {
        return \DateTimeImmutable::createFromFormat(
            'Y-m-d H:i:s',
            $date->format('Y-m-d H:i:s'),
            new \DateTimeZone(self::SESSION_TIMEZONE),
        ) ?: null;
    }
}
