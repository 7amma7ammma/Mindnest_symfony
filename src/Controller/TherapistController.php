<?php

namespace App\Controller;

use App\Entity\TherapySession;
use App\Exception\SchedulingConflictException;
use App\Form\TherapySessionType;
use App\Repository\TherapySessionRepository;
use App\Repository\UserRepository;
use App\Service\AI\AiServicesHub;
use App\Service\EmailNotificationService;
use App\Service\PushNotificationService;
use App\Service\SchedulingConflictChecker;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/frontoffice/therapist')]
class TherapistController extends AbstractController
{
    private const SESSION_TIMEZONE = 'Africa/Tunis';

    public function __construct(
        private readonly EmailNotificationService $emailNotifier,
        private readonly PushNotificationService $pushNotifier,
    ) {}

    #[Route('/dashboard', name: 'front_therapist_dashboard', methods: ['GET'])]
    public function dashboard(
        Request $request,
        TherapySessionRepository $sessions,
        UserRepository $users,
        AiServicesHub $aiHub,
    ): Response {
        $therapistId = $request->getSession()->get('user_id');
        $role = (string) $request->getSession()->get('user_role', '');

        if (!$therapistId) {
            return $this->redirectToRoute('login');
        }

        if ($role !== 'THERAPIST') {
            return $this->redirectToRoute('front_session_index');
        }

        $sessions->resolvePassedSessionStatuses();

        $therapist = $users->find($therapistId);
        $mySessions = $sessions->findByTherapist((int) $therapistId);

        $filters = $this->getFilters($request);
        $filteredSessions = $this->applyFilters(array_values($mySessions), $filters);

        $feedbackCount = 0;
        $ratingTotal = 0;
        $ratingCount = 0;

        foreach ($mySessions as $session) {
            foreach ($session->getFeedbacks() as $feedback) {
                ++$feedbackCount;

                if ($feedback->getRating() !== null) {
                    $ratingTotal += (int) $feedback->getRating();
                    ++$ratingCount;
                }
            }
        }

        $stats = [
            'total' => count($mySessions),
            'scheduled' => count(array_filter($mySessions, static fn (TherapySession $session): bool => $session->getSessionStatus() === 'Scheduled')),
            'completed' => count(array_filter($mySessions, static fn (TherapySession $session): bool => $session->getSessionStatus() === 'Completed')),
            'cancelled' => count(array_filter($mySessions, static fn (TherapySession $session): bool => $session->getSessionStatus() === 'Cancelled')),
            'feedbackCount' => $feedbackCount,
            'averageRating' => $ratingCount > 0 ? round($ratingTotal / $ratingCount, 1) : null,
        ];

        return $this->render('front_office/therapist/dashboard.html.twig', [
            'therapist' => $therapist,
            'sessions' => $filteredSessions,
            'stats' => $stats,
            'filters' => $filters,
            'insights' => $therapist !== null ? $aiHub->buildTherapistInsights($therapist) : null,
            'next_session' => $sessions->findNextScheduledForTherapist((int) $therapistId),
        ]);
    }

    #[Route('/sessions/{id}', name: 'front_therapist_session_show', methods: ['GET'])]
    public function showSession(
        Request $request,
        TherapySession $session,
        TherapySessionRepository $sessions,
        EntityManagerInterface $entityManager,
    ): Response {
        $sessions->resolvePassedSessionStatuses();
        $entityManager->refresh($session);

        if ($guard = $this->requireOwnedSession($request, $session)) {
            return $guard;
        }

        return $this->render('front_office/therapist/session_show.html.twig', [
            'session' => $session,
        ]);
    }

    #[Route('/sessions/{id}/edit', name: 'front_therapist_session_edit', methods: ['GET', 'POST'])]
    public function editSession(
        Request $request,
        TherapySession $session,
        TherapySessionRepository $sessions,
        EntityManagerInterface $entityManager,
        SchedulingConflictChecker $conflictChecker,
    ): Response {
        $sessions->resolvePassedSessionStatuses();
        $entityManager->refresh($session);

        if ($guard = $this->requireOwnedSession($request, $session)) {
            return $guard;
        }

        $originalDate = $session->getSessionDate();
        $this->applySuggestedSlot($request, $session);

        $form = $this->createForm(TherapySessionType::class, $session, [
            'allow_therapist_choice' => false,
            'allow_status' => true,
            'status_choices' => ['Scheduled', 'Completed'],
        ]);
        $form->handleRequest($request);
        $this->applySubmittedSuggestedSlot($request, $session);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $conflictChecker->assertNoConflict($session);
            } catch (SchedulingConflictException $e) {
                $this->addFlash('error', $e->getMessage());
                $this->addSuggestionFlashes($e);

                return $this->render('front_office/therapist/edit_session.html.twig', [
                    'session' => $session,
                    'form' => $form->createView(),
                    'conflict_suggestions' => $e->getSuggestedSlots(),
                ]);
            }

            $newDate = $session->getSessionDate();
            $isRescheduled = $originalDate !== null
                && $newDate !== null
                && $originalDate->getTimestamp() !== $newDate->getTimestamp();

            if ($isRescheduled && $session->getRescheduledFrom() === null) {
                $session->setRescheduledFrom($originalDate);
            }

            $entityManager->flush();

            if ($isRescheduled) {
                $this->emailNotifier->sendSessionRescheduled($session, $originalDate);
                $this->pushNotifier->sendRescheduleNotification($session, $originalDate);
            }

            $this->addFlash('success', 'Session updated successfully.');

            return $this->redirectToRoute('front_therapist_session_show', ['id' => $session->getId()]);
        }

        return $this->render('front_office/therapist/edit_session.html.twig', [
            'session' => $session,
            'form' => $form->createView(),
            'conflict_suggestions' => [],
        ]);
    }

    #[Route('/sessions/{id}/delete', name: 'front_therapist_session_delete', methods: ['POST'])]
    public function deleteSession(
        Request $request,
        TherapySession $session,
        TherapySessionRepository $sessions,
        EntityManagerInterface $entityManager,
    ): Response {
        $sessions->resolvePassedSessionStatuses();
        $entityManager->refresh($session);

        if ($guard = $this->requireOwnedSession($request, $session)) {
            return $guard;
        }

        if (!$this->isCsrfTokenValid('delete_therapist_session_' . $session->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Invalid delete request.');

            return $this->redirectToRoute('front_therapist_dashboard');
        }

        $patientName = $session->getPatient()?->getName() ?? 'this patient';
        $entityManager->remove($session);
        $entityManager->flush();
        $this->addFlash('success', sprintf('Session with %s deleted successfully.', $patientName));

        return $this->redirectToRoute('front_therapist_dashboard');
    }

    #[Route('/sessions/{id}/cancel', name: 'front_therapist_session_cancel', methods: ['POST'])]
    public function cancelSession(
        Request $request,
        TherapySession $session,
        TherapySessionRepository $sessions,
        EntityManagerInterface $entityManager,
    ): Response {
        $sessions->resolvePassedSessionStatuses();
        $entityManager->refresh($session);

        if ($guard = $this->requireOwnedSession($request, $session)) {
            return $guard;
        }

        if ($session->getSessionStatus() !== 'Scheduled') {
            $this->addFlash('error', 'Only scheduled sessions can be cancelled.');

            return $this->redirectToRoute('front_therapist_session_show', ['id' => $session->getId()]);
        }

        if (!$this->isCsrfTokenValid('cancel_therapist_session_' . $session->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Invalid cancel request.');

            return $this->redirectToRoute('front_therapist_session_show', ['id' => $session->getId()]);
        }

        $reason = trim((string) $request->request->get('cancel_reason', ''));
        $custom = trim((string) $request->request->get('cancel_reason_custom', ''));

        if (!in_array($reason, array_values(TherapySession::CANCEL_REASONS), true)) {
            $this->addFlash('error', 'Please select a valid cancellation reason.');

            return $this->redirectToRoute('front_therapist_session_show', ['id' => $session->getId(), 'openCancel' => 1]);
        }

        if ($reason === 'other' && $custom === '') {
            $this->addFlash('error', 'Please describe the cancellation reason.');

            return $this->redirectToRoute('front_therapist_session_show', ['id' => $session->getId(), 'openCancel' => 1]);
        }

        $session->setSessionStatus('Cancelled');
        $session->setCancelReason($reason);
        $session->setCancelReasonCustom($reason === 'other' ? $custom : null);
        $entityManager->flush();

        $this->emailNotifier->sendSessionCancelled($session);
        $this->pushNotifier->sendCancellationNotification($session);

        $this->addFlash('success', 'Session cancelled successfully.');

        return $this->redirectToRoute('front_therapist_session_show', ['id' => $session->getId()]);
    }

    private function addSuggestionFlashes(SchedulingConflictException $e): void
    {
        if ($e->getSuggestedSlots() === []) {
            return;
        }

        $this->addFlash('info', 'Suggested slots: ' . implode(', ', array_map(
            static fn (\DateTimeInterface $slot): string => $slot->format('D d M Y \a\t H:i'),
            $e->getSuggestedSlots(),
        )) . '.');
    }

    private function applySuggestedSlot(Request $request, TherapySession $session): void
    {
        if (!$request->isMethod('GET')) {
            return;
        }

        $suggestedAt = trim((string) $request->query->get('suggested_at', ''));
        if ($suggestedAt !== '') {
            $date = \DateTime::createFromFormat(
                'Y-m-d\TH:i',
                $suggestedAt,
                new \DateTimeZone(self::SESSION_TIMEZONE),
            );

            if ($date instanceof \DateTime) {
                $session->setSessionDate($date);
            }
        }

        $duration = (int) $request->query->get('duration_minutes', 0);
        if (in_array($duration, [30, 45, 60, 90, 120], true)) {
            $session->setDurationMinutes($duration);
        }
    }

    private function applySubmittedSuggestedSlot(Request $request, TherapySession $session): void
    {
        if (!$request->isMethod('POST')) {
            return;
        }

        $suggestedAt = trim((string) $request->request->get('use_suggested_at', ''));
        if ($suggestedAt === '') {
            return;
        }

        $date = \DateTime::createFromFormat(
            'Y-m-d\TH:i',
            $suggestedAt,
            new \DateTimeZone(self::SESSION_TIMEZONE),
        );

        if ($date instanceof \DateTime) {
            $session->setSessionDate($date);
        }
    }

    private function requireTherapist(Request $request): ?Response
    {
        $therapistId = $request->getSession()->get('user_id');
        $role = (string) $request->getSession()->get('user_role', '');

        if (!$therapistId) {
            return $this->redirectToRoute('login');
        }

        if ($role !== 'THERAPIST') {
            return $this->redirectToRoute('front_session_index');
        }

        return null;
    }

    /**
     * @return array{
     *     patient:string,
     *     status:string,
     *     duration:string,
     *     date_from:string,
     *     date_to:string,
     *     sort:string,
     *     dir:string
     * }
     */
    private function getFilters(Request $request): array
    {
        return [
            'patient' => trim((string) $request->query->get('patient', '')),
            'status' => trim((string) $request->query->get('status', '')),
            'duration' => trim((string) $request->query->get('duration', '')),
            'date_from' => trim((string) $request->query->get('date_from', '')),
            'date_to' => trim((string) $request->query->get('date_to', '')),
            'sort' => trim((string) $request->query->get('sort', 'date')),
            'dir' => trim((string) $request->query->get('dir', 'DESC')),
        ];
    }

    /**
     * @param list<TherapySession> $sessions
     * @param array{
     *     patient:string,
     *     status:string,
     *     duration:string,
     *     date_from:string,
     *     date_to:string,
     *     sort:string,
     *     dir:string
     * } $filters
     * @return list<TherapySession>
     */
    private function applyFilters(array $sessions, array $filters): array
    {
        if ($filters['patient'] !== '') {
            $search = strtolower($filters['patient']);
            $sessions = array_filter($sessions, static function (TherapySession $session) use ($search): bool {
                $patientName = $session->getPatient()?->getName() ?? '';

                return str_contains(strtolower($patientName), $search);
            });
        }

        if ($filters['status'] !== '') {
            $sessions = array_filter($sessions, static fn (TherapySession $session): bool => $session->getSessionStatus() === $filters['status']);
        }

        if ($filters['duration'] !== '') {
            $duration = (int) $filters['duration'];
            $sessions = array_filter($sessions, static fn (TherapySession $session): bool => $session->getDurationMinutes() === $duration);
        }

        if ($filters['date_from'] !== '') {
            $dateFrom = \DateTime::createFromFormat('Y-m-d', $filters['date_from']);
            if ($dateFrom) {
                $sessions = array_filter($sessions, static function (TherapySession $session) use ($dateFrom): bool {
                    $sessionDate = $session->getSessionDate();

                    return $sessionDate && $sessionDate >= $dateFrom;
                });
            }
        }

        if ($filters['date_to'] !== '') {
            $dateTo = \DateTime::createFromFormat('Y-m-d', $filters['date_to']);
            if ($dateTo) {
                $dateTo->setTime(23, 59, 59);
                $sessions = array_filter($sessions, static function (TherapySession $session) use ($dateTo): bool {
                    $sessionDate = $session->getSessionDate();

                    return $sessionDate && $sessionDate <= $dateTo;
                });
            }
        }

        usort($sessions, function (TherapySession $a, TherapySession $b) use ($filters): int {
            $sortField = $filters['sort'];
            $direction = $filters['dir'] === 'ASC' ? 1 : -1;

            $aVal = match ($sortField) {
                'therapist' => $a->getPsychologist()?->getName() ?? '',
                'patient' => $a->getPatient()?->getName() ?? '',
                'duration' => $a->getDurationMinutes(),
                'status' => $a->getSessionStatus(),
                default => $a->getSessionDate()?->format('U') ?? 0,
            };

            $bVal = match ($sortField) {
                'therapist' => $b->getPsychologist()?->getName() ?? '',
                'patient' => $b->getPatient()?->getName() ?? '',
                'duration' => $b->getDurationMinutes(),
                'status' => $b->getSessionStatus(),
                default => $b->getSessionDate()?->format('U') ?? 0,
            };

            if ($aVal === $bVal) {
                return 0;
            }

            return ($aVal < $bVal ? -1 : 1) * $direction;
        });

        return $sessions;
    }

    private function requireOwnedSession(Request $request, TherapySession $session): ?Response
    {
        if ($guard = $this->requireTherapist($request)) {
            return $guard;
        }

        $therapistId = (int) $request->getSession()->get('user_id');
        if ($session->getPsychologist()?->getId() !== $therapistId) {
            $this->addFlash('error', 'You can only edit sessions assigned to your profile.');

            return $this->redirectToRoute('front_therapist_dashboard');
        }

        return null;
    }
}
