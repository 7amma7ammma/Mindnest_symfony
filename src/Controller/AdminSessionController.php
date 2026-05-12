<?php

namespace App\Controller;

use App\Entity\TherapySession;
use App\Exception\SchedulingConflictException;
use App\Form\TherapySessionType;
use App\Repository\SessionFeedbackRepository;
use App\Repository\TherapySessionRepository;
use App\Repository\UserRepository;
use App\Service\SchedulingConflictChecker;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/backoffice/sessions')]
class AdminSessionController extends AbstractController
{
    private const SESSION_TIMEZONE = 'Africa/Tunis';

    #[Route('', name: 'back_session_index', methods: ['GET'])]
    public function index(
        Request $request,
        TherapySessionRepository $sessions,
        UserRepository $users,
        SessionFeedbackRepository $feedbacks,
    ): Response {
        if ($guard = $this->requireAdmin($request)) {
            return $guard;
        }

        $sessions->resolvePassedSessionStatuses();

        $filters = [
            'status' => (string) $request->query->get('status', ''),
            'therapist' => (string) $request->query->get('therapist', ''),
            'patient' => (string) $request->query->get('patient', ''),
            'date_from' => (string) $request->query->get('date_from', ''),
            'date_to' => (string) $request->query->get('date_to', ''),
            'sort' => (string) $request->query->get('sort', 'date'),
            'dir' => (string) $request->query->get('dir', 'DESC'),
        ];

        $allSessions = $sessions->findAll();
        $filteredSessions = $sessions->findAdminFiltered($filters);
        $allFeedbacks = $feedbacks->findAdminFiltered();

        $visibleCount = count($filteredSessions);
        $avgDuration = $visibleCount > 0
            ? round(array_sum(array_map(static fn (TherapySession $session): int => $session->getDurationMinutes(), $filteredSessions)) / $visibleCount)
            : 0;
        $reviewedCount = count(array_filter($allSessions, static fn (TherapySession $session): bool => $session->getLatestFeedback() !== null));
        $flaggedFeedbackCount = count(array_filter(
            $allFeedbacks,
            static function ($feedback): bool {
                $rating = $feedback->getRating();

                return $rating !== null && $rating > 0 && $rating <= 2;
            }
        ));

        return $this->render('back_office/therapy_session/index.html.twig', [
            'sessions' => $filteredSessions,
            'recentFeedbacks' => array_slice($allFeedbacks, 0, 5),
            'filters' => $filters,
            'statuses' => TherapySession::STATUSES,
            'therapists' => $users->findByRole('THERAPIST'),
            'patients' => $users->findByRole('PATIENT'),
            'stats' => [
                'total' => count($allSessions),
                'visible' => $visibleCount,
                'scheduled' => count(array_filter($allSessions, static fn (TherapySession $session): bool => $session->getSessionStatus() === 'Scheduled')),
                'completed' => count(array_filter($allSessions, static fn (TherapySession $session): bool => $session->getSessionStatus() === 'Completed')),
                'avg_duration' => $avgDuration,
                'reviewed' => $reviewedCount,
            ],
            'feedbackStats' => [
                'total' => count($allFeedbacks),
                'flagged' => $flaggedFeedbackCount,
            ],
            'userStats' => [
                'patients' => count($users->findByRole('PATIENT')),
                'therapists' => count($users->findByRole('THERAPIST')),
            ],
        ]);
    }

    #[Route('/{id}/edit', name: 'back_session_edit', methods: ['GET', 'POST'])]
    public function edit(
        Request $request,
        TherapySession $session,
        TherapySessionRepository $sessions,
        EntityManagerInterface $entityManager,
        SchedulingConflictChecker $conflictChecker,
    ): Response {
        if ($guard = $this->requireAdmin($request)) {
            return $guard;
        }

        $sessions->resolvePassedSessionStatuses();
        $entityManager->refresh($session);
        $this->applySuggestedSlot($request, $session);

        $form = $this->createForm(TherapySessionType::class, $session, [
            'allow_status' => true,
        ]);
        $form->handleRequest($request);
        $this->applySubmittedSuggestedSlot($request, $session);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $conflictChecker->assertNoConflict($session);
            } catch (SchedulingConflictException $e) {
                $this->addFlash('error', $e->getMessage());

                $slots = $e->getSuggestedSlots();
                if (count($slots) > 0) {
                    $formatted = array_map(
                        static fn (\DateTimeInterface $dt): string => $dt->format('D d M Y \a\t H:i'),
                        $slots
                    );
                    $this->addFlash('info', 'Suggested slots: ' . implode(', ', $formatted) . '.');
                }

                return $this->render('back_office/therapy_session/edit.html.twig', [
                    'session' => $session,
                    'form' => $form->createView(),
                    'conflict_suggestions' => $e->getSuggestedSlots(),
                ]);
            }

            $entityManager->flush();
            $this->addFlash('success', sprintf('Session #%d updated successfully.', $session->getId()));

            return $this->redirectToRoute('back_session_index');
        }

        return $this->render('back_office/therapy_session/edit.html.twig', [
            'session' => $session,
            'form' => $form->createView(),
            'conflict_suggestions' => [],
        ]);
    }

    #[Route('/{id}/delete', name: 'back_session_delete', methods: ['POST'])]
    public function delete(
        Request $request,
        TherapySession $session,
        EntityManagerInterface $entityManager
    ): Response {
        if ($guard = $this->requireAdmin($request)) {
            return $guard;
        }

        if (!$this->isCsrfTokenValid('delete_session_' . $session->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Invalid delete request.');

            return $this->redirectToRoute('back_session_index');
        }

        $sessionId = $session->getId();
        $entityManager->remove($session);
        $entityManager->flush();
        $this->addFlash('success', sprintf('Session #%d has been deleted.', $sessionId));

        return $this->redirectToRoute('back_session_index');
    }

    private function requireAdmin(Request $request): ?Response
    {
        $userId = $request->getSession()->get('user_id');
        $role = (string) $request->getSession()->get('user_role', '');

        if (!$userId) {
            return $this->redirectToRoute('login');
        }

        return match ($role) {
            'ADMIN' => null,
            'THERAPIST' => $this->redirectToRoute('front_therapist_dashboard'),
            default => $this->redirectToRoute('front_content_index'),
        };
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
}
