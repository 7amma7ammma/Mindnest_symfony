<?php

namespace App\Controller;

use App\Entity\TherapySession;
use App\Exception\SchedulingConflictException;
use App\Repository\TherapySessionRepository;
use App\Service\SessionExperienceService;
use App\Service\SchedulingConflictChecker;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/session-experience')]
class SessionExperienceController extends AbstractController
{
    private const SESSION_TIMEZONE = 'Africa/Tunis';

    #[Route('/search', name: 'session_experience_search', methods: ['GET'])]
    public function search(
        Request $request,
        TherapySessionRepository $sessions,
        SessionExperienceService $experienceService,
    ): JsonResponse {
        [$userId, $scope] = $this->resolveActor($request);
        if ($userId === null) {
            return $this->json(['ok' => false, 'error' => 'Authentication required.'], Response::HTTP_UNAUTHORIZED);
        }

        $filters = $this->extractFilters($request);
        $results = $sessions->findExperienceSessions($scope, $userId, $filters);

        return $this->json([
            'ok' => true,
            'scope' => $scope,
            'payload' => $experienceService->buildSearchPayload($results, $scope, (string) ($filters['q'] ?? '')),
        ]);
    }

    #[Route('/calendar', name: 'session_experience_calendar', methods: ['GET'])]
    public function calendar(
        Request $request,
        TherapySessionRepository $sessions,
        SessionExperienceService $experienceService,
    ): JsonResponse {
        [$userId, $scope] = $this->resolveActor($request);
        if ($userId === null) {
            return $this->json(['ok' => false, 'error' => 'Authentication required.'], Response::HTTP_UNAUTHORIZED);
        }

        $filters = $this->extractFilters($request);
        $results = $sessions->findExperienceSessions($scope, $userId, $filters);

        return $this->json([
            'ok' => true,
            'scope' => $scope,
            'events' => $experienceService->buildCalendarEvents($results, $scope),
        ]);
    }

    #[Route('/{id}/move', name: 'session_experience_move', methods: ['POST'])]
    public function move(
        int $id,
        Request $request,
        TherapySessionRepository $sessions,
        SchedulingConflictChecker $conflictChecker,
        EntityManagerInterface $entityManager,
    ): JsonResponse {
        [$userId, $scope] = $this->resolveActor($request);
        if ($userId === null) {
            return $this->json(['ok' => false, 'error' => 'Authentication required.'], Response::HTTP_UNAUTHORIZED);
        }

        $session = $sessions->find($id);
        if ($session === null) {
            return $this->json(['ok' => false, 'error' => 'Session not found.'], Response::HTTP_NOT_FOUND);
        }

        if (!$this->canEditSession($session, $scope, $userId)) {
            return $this->json(['ok' => false, 'error' => 'You cannot edit this session.'], Response::HTTP_FORBIDDEN);
        }

        if ($session->getSessionStatus() !== 'Scheduled') {
            return $this->json(['ok' => false, 'error' => 'Only scheduled sessions can be moved from the calendar.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $payload = json_decode($request->getContent(), true);
        $start = $payload['start'] ?? null;

        if (!is_string($start) || trim($start) === '') {
            return $this->json(['ok' => false, 'error' => 'Missing target start time.'], Response::HTTP_BAD_REQUEST);
        }

        try {
            $newStart = new \DateTimeImmutable($start, new \DateTimeZone(self::SESSION_TIMEZONE));
        } catch (\Throwable) {
            return $this->json(['ok' => false, 'error' => 'Invalid target start time.'], Response::HTTP_BAD_REQUEST);
        }

        $originalStart = $session->getSessionDate();
        $session->setSessionDate($newStart);

        try {
            $conflictChecker->assertNoConflict($session);
            $entityManager->flush();
        } catch (SchedulingConflictException $e) {
            if ($originalStart !== null) {
                $session->setSessionDate($originalStart);
            }

            return $this->json([
                'ok' => false,
                'error' => $e->getMessage(),
                'suggestions' => array_map(
                    static fn (\DateTimeInterface $slot): array => [
                        'label' => $slot->format('D d M Y H:i'),
                        'start' => $slot->format('Y-m-d\TH:i:s'),
                    ],
                    $e->getSuggestedSlots()
                ),
            ], Response::HTTP_CONFLICT);
        }

        return $this->json([
            'ok' => true,
            'message' => 'Session moved successfully.',
            'session_id' => $session->getId(),
            'start' => $newStart->format('Y-m-d\TH:i:s'),
        ]);
    }

    /**
     * @return array{0: ?int, 1: string}
     */
    private function resolveActor(Request $request): array
    {
        $userId = $request->getSession()->get('user_id');
        $role = (string) $request->getSession()->get('user_role', '');

        if (!$userId) {
            return [null, 'guest'];
        }

        return match ($role) {
            'ADMIN' => [(int) $userId, 'admin'],
            'THERAPIST' => [(int) $userId, 'therapist'],
            default => [(int) $userId, 'patient'],
        };
    }

    /**
     * @return array<string, string>
     */
    private function extractFilters(Request $request): array
    {
        return [
            'q' => trim((string) $request->query->get('q', '')),
            'status' => trim((string) $request->query->get('status', '')),
            'therapist' => trim((string) $request->query->get('therapist', '')),
            'patient' => trim((string) $request->query->get('patient', '')),
            'date_from' => trim((string) $request->query->get('date_from', '')),
            'date_to' => trim((string) $request->query->get('date_to', '')),
            'sort' => trim((string) $request->query->get('sort', 'date')),
            'dir' => trim((string) $request->query->get('dir', 'ASC')),
            'feedback' => trim((string) $request->query->get('feedback', '')),
        ];
    }

    private function canEditSession(TherapySession $session, string $scope, int $userId): bool
    {
        return match ($scope) {
            'admin' => true,
            'therapist' => $session->getPsychologist()?->getId() === $userId,
            default => $session->getPatient()?->getId() === $userId,
        };
    }
}
