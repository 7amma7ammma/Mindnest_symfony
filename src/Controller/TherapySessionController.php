<?php

namespace App\Controller;

use App\Entity\TherapySession;
use App\Exception\SchedulingConflictException;
use App\Form\TherapySessionType;
use App\Repository\SessionFeedbackRepository;
use App\Repository\TherapySessionRepository;
use App\Repository\UserRepository;
use App\Service\AI\AiServicesHub;
use App\Service\CurrencyConversionService;
use App\Service\EmailNotificationService;
use App\Service\PushNotificationService;
use App\Service\SchedulingConflictChecker;
use App\Service\SessionReminderService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/frontoffice/sessions')]
class TherapySessionController extends AbstractController
{
    private const PRICE_TND = 80.0;
    private const SESSION_TIMEZONE = 'Africa/Tunis';

    public function __construct(
        private readonly EmailNotificationService $emailNotifier,
        private readonly PushNotificationService $pushNotifier,
        private readonly CurrencyConversionService $currency,
    ) {}

    #[Route('', name: 'front_session_index', methods: ['GET'])]
    public function index(
        Request $request,
        TherapySessionRepository $sessions,
        SessionReminderService $reminders,
    ): Response {
        if ($guard = $this->requirePatient($request)) {
            return $guard;
        }

        $sessions->resolvePassedSessionStatuses();
        $reminders->sendDueReminders();

        $patientId = (int) $request->getSession()->get('user_id');
        $filters = [
            'therapist' => (string) $request->query->get('therapist', ''),
            'status' => (string) $request->query->get('status', ''),
            'duration' => (string) $request->query->get('duration', ''),
            'date_from' => (string) $request->query->get('date_from', ''),
            'date_to' => (string) $request->query->get('date_to', ''),
            'sort' => (string) $request->query->get('sort', 'date'),
            'dir' => (string) $request->query->get('dir', 'DESC'),
        ];

        return $this->render('front_office/therapy_session/index.html.twig', [
            'sessions' => $sessions->findForPatientFiltered($patientId, $filters),
            'next_session' => $sessions->findNextScheduledForPatient($patientId),
            'stats' => $sessions->getStatsForPatient($patientId),
            'filters' => $filters,
            'statuses' => TherapySession::STATUSES,
            'price_tnd' => self::PRICE_TND,
            'price_conversions' => $this->convertPrices(),
        ]);
    }

    #[Route('/new', name: 'front_session_new', methods: ['GET', 'POST'])]
    public function new(
        Request $request,
        EntityManagerInterface $entityManager,
        UserRepository $users,
        TherapySessionRepository $sessions,
        SchedulingConflictChecker $conflictChecker,
        AiServicesHub $aiHub,
    ): Response {
        if ($guard = $this->requirePatient($request)) {
            return $guard;
        }

        $patientId = (int) $request->getSession()->get('user_id');
        $patient = $users->find($patientId);

        if ($patient === null) {
            $request->getSession()->invalidate();
            $this->addFlash('error', 'Your session expired. Please sign in again.');

            return $this->redirectToRoute('login');
        }

        $session = (new TherapySession())
            ->setPatient($patient)
            ->setSessionStatus('Scheduled');

        $rescheduleSource = $this->resolveRescheduleSource($request, $sessions, $patientId);
        if ($rescheduleSource !== null) {
            $session
                ->setPsychologist($rescheduleSource->getPsychologist())
                ->setDurationMinutes($rescheduleSource->getDurationMinutes())
                ->setSessionNotes($rescheduleSource->getSessionNotes())
                ->setRescheduledFrom($rescheduleSource->getSessionDate());
        }

        $this->applySuggestedSlot($request, $session, $users);

        $recommendedTherapists = [];
        $noShowRisk = 0.0;

        if (!$request->isMethod('POST')) {
            $recommendedTherapists = $aiHub->recommendTherapists(
                $patient,
                $session->getSessionDate(),
                $session->getDurationMinutes(),
            );

            if ($session->getPsychologist() === null && isset($recommendedTherapists[0]['therapist'])) {
                $session->setPsychologist($recommendedTherapists[0]['therapist']);
            }

            $noShowRisk = $aiHub->predictNoShow($patient, $session);
        }

        $form = $this->createForm(TherapySessionType::class, $session);
        $form->handleRequest($request);
        $this->applySubmittedSuggestedSlot($request, $session);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $conflictChecker->assertNoConflict($session);
            } catch (SchedulingConflictException $e) {
                $this->addFlash('error', $e->getMessage());
                $this->addSuggestionFlashes($e);
                $recommendedTherapists = $aiHub->recommendTherapists(
                    $patient,
                    $session->getSessionDate(),
                    $session->getDurationMinutes(),
                );
                $noShowRisk = $aiHub->predictNoShow($patient, $session);

                return $this->render('front_office/therapy_session/new.html.twig', [
                    'form' => $form->createView(),
                    'conflict_suggestions' => $e->getSuggestedSlots(),
                    'recommended_therapists' => $recommendedTherapists,
                    'no_show_risk' => $noShowRisk,
                    'reschedule_source' => $rescheduleSource,
                ]);
            }

            $entityManager->persist($session);
            $entityManager->flush();

            $this->emailNotifier->sendSessionBooked($session);
            $this->pushNotifier->sendSessionBooked($session);

            $this->addFlash('success', 'Session booked successfully.');

            return $this->redirectToRoute('front_session_index');
        }

        if ($form->isSubmitted()) {
            $formMessages = $this->collectFormErrorMessages($form);
            $this->addFlash(
                'error',
                $formMessages === []
                    ? 'Please check the session details and try again.'
                    : 'The session was not booked: ' . implode(' ', $formMessages)
            );

            $recommendedTherapists = $aiHub->recommendTherapists(
                $patient,
                $session->getSessionDate(),
                $session->getDurationMinutes(),
            );
            $noShowRisk = $aiHub->predictNoShow($patient, $session);
        }

        return $this->render('front_office/therapy_session/new.html.twig', [
            'form' => $form->createView(),
            'conflict_suggestions' => [],
            'recommended_therapists' => $recommendedTherapists,
            'no_show_risk' => $noShowRisk,
            'reschedule_source' => $rescheduleSource,
        ]);
    }

    #[Route('/{id}', name: 'front_session_show', methods: ['GET'])]
    public function show(
        Request $request,
        TherapySession $session,
        SessionFeedbackRepository $feedbacks,
        TherapySessionRepository $sessions,
        EntityManagerInterface $entityManager,
    ): Response {
        $sessions->resolvePassedSessionStatuses();
        $entityManager->refresh($session);

        if ($guard = $this->requireOwnedSession($request, $session)) {
            return $guard;
        }

        $patientId = (int) $request->getSession()->get('user_id');
        $feedback = null;
        if ($session->getSessionStatus() === 'Completed') {
            $feedback = $feedbacks->findOneForSessionAndPatient($session->getId() ?? 0, $patientId);
        }

        return $this->render('front_office/therapy_session/show.html.twig', [
            'session' => $session,
            'feedback' => $feedback,
            'price_tnd' => self::PRICE_TND,
            'price_conversions' => $this->convertPrices(),
        ]);
    }

    #[Route('/{id}/edit', name: 'front_session_edit_patient', methods: ['GET', 'POST'])]
    public function editPatient(
        Request $request,
        TherapySession $session,
        EntityManagerInterface $entityManager,
        SchedulingConflictChecker $conflictChecker,
    ): Response {
        if ($guard = $this->requireOwnedSession($request, $session)) {
            return $guard;
        }

        if ($session->getSessionStatus() !== 'Scheduled') {
            $this->addFlash('error', 'Only scheduled sessions can be rescheduled.');

            return $this->redirectToRoute('front_session_show', ['id' => $session->getId()]);
        }

        $originalDate = $session->getSessionDate();

        $this->applySuggestedSlot($request, $session);

        $form = $this->createForm(TherapySessionType::class, $session, [
            'allow_therapist_choice' => false,
        ]);
        $form->handleRequest($request);
        $this->applySubmittedSuggestedSlot($request, $session);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $conflictChecker->assertNoConflict($session);
            } catch (SchedulingConflictException $e) {
                $this->addFlash('error', $e->getMessage());
                $this->addSuggestionFlashes($e);

                return $this->render('front_office/therapy_session/edit.html.twig', [
                    'form' => $form->createView(),
                    'session' => $session,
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

            return $this->redirectToRoute('front_session_index');
        }

        return $this->render('front_office/therapy_session/edit.html.twig', [
            'form' => $form->createView(),
            'session' => $session,
            'conflict_suggestions' => [],
        ]);
    }

    #[Route('/{id}/delete', name: 'front_session_delete', methods: ['POST'])]
    public function delete(
        Request $request,
        TherapySession $session,
        EntityManagerInterface $entityManager,
    ): Response {
        if ($guard = $this->requireOwnedSession($request, $session)) {
            return $guard;
        }

        if (!$this->isCsrfTokenValid('delete_session_' . $session->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Invalid delete request.');

            return $this->redirectToRoute('front_session_show', ['id' => $session->getId()]);
        }

        $entityManager->remove($session);
        $entityManager->flush();
        $this->addFlash('success', 'Session deleted successfully.');

        return $this->redirectToRoute('front_session_index');
    }

    #[Route('/{id}/cancel', name: 'front_session_cancel', methods: ['POST'])]
    public function cancel(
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

            return $this->redirectToRoute('front_session_show', ['id' => $session->getId()]);
        }

        if (!$this->isCsrfTokenValid('cancel_session_' . $session->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Invalid cancel request.');

            return $this->redirectToRoute('front_session_show', ['id' => $session->getId()]);
        }

        $reason = trim((string) $request->request->get('cancel_reason', ''));
        $custom = trim((string) $request->request->get('cancel_reason_custom', ''));

        if (!in_array($reason, array_values(TherapySession::CANCEL_REASONS), true)) {
            $this->addFlash('error', 'Please select a valid cancellation reason.');

            return $this->redirectToRoute('front_session_show', ['id' => $session->getId(), 'openCancel' => 1]);
        }

        if ($reason === 'other' && $custom === '') {
            $this->addFlash('error', 'Please describe your cancellation reason.');

            return $this->redirectToRoute('front_session_show', ['id' => $session->getId(), 'openCancel' => 1]);
        }

        $session->setSessionStatus('Cancelled');
        $session->setCancelReason($reason);
        $session->setCancelReasonCustom($reason === 'other' ? $custom : null);

        $entityManager->flush();

        $this->emailNotifier->sendSessionCancelled($session);
        $this->pushNotifier->sendCancellationNotification($session);

        $this->addFlash('success', 'Session cancelled successfully. You can book a replacement slot whenever you are ready.');

        return $this->redirectToRoute('front_session_show', ['id' => $session->getId()]);
    }

    /**
     * @return array<string, float>
     */
    private function convertPrices(): array
    {
        return $this->currency->convertBundle(self::PRICE_TND, 'TND', ['USD', 'EUR', 'GBP']);
    }

    private function addSuggestionFlashes(SchedulingConflictException $e): void
    {
        $slots = $e->getSuggestedSlots();
        if ($slots === []) {
            return;
        }

        $this->addFlash('info', 'Suggested available slots: ' . implode(', ', array_map(
            static fn (\DateTimeInterface $slot): string => $slot->format('D d M Y \a\t H:i'),
            $slots,
        )) . '.');
    }

    private function applySuggestedSlot(
        Request $request,
        TherapySession $session,
        ?UserRepository $users = null,
    ): void {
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

        $therapistId = (int) $request->query->get('therapist_id', 0);
        if ($users !== null && $therapistId > 0) {
            $therapist = $users->find($therapistId);
            if ($therapist !== null && $therapist->getRole() === 'THERAPIST') {
                $session->setPsychologist($therapist);
            }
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

    private function resolveRescheduleSource(
        Request $request,
        TherapySessionRepository $sessions,
        int $patientId,
    ): ?TherapySession {
        $sourceId = (int) $request->query->get('reschedule_from', 0);
        if ($sourceId <= 0) {
            return null;
        }

        $source = $sessions->find($sourceId);
        if ($source === null || $source->getPatient()?->getId() !== $patientId) {
            return null;
        }

        return $source;
    }

    private function requirePatient(Request $request): ?Response
    {
        $userId = $request->getSession()->get('user_id');
        $role = (string) $request->getSession()->get('user_role', '');

        if (!$userId) {
            return $this->redirectToRoute('login');
        }
        if ($role === 'THERAPIST') {
            return $this->redirectToRoute('front_therapist_dashboard');
        }
        if ($role === 'ADMIN') {
            return $this->redirectToRoute('back_content_index');
        }

        return null;
    }

    private function requireOwnedSession(Request $request, TherapySession $session): ?Response
    {
        if ($guard = $this->requirePatient($request)) {
            return $guard;
        }

        $patientId = (int) $request->getSession()->get('user_id');
        if ($session->getPatient()?->getId() !== $patientId) {
            $this->addFlash('error', 'You can only access your own sessions.');

            return $this->redirectToRoute('front_session_index');
        }

        return null;
    }

    /**
     * @return string[]
     */
    /**
     * @param \Symfony\Component\Form\FormInterface<mixed> $form
     * @return string[]
     */
    private function collectFormErrorMessages(\Symfony\Component\Form\FormInterface $form): array
    {
        $messages = [];

        foreach ($form->getErrors(true) as $error) {
            $message = trim($error->getMessage());
            if ($message !== '' && !in_array($message, $messages, true)) {
                $messages[] = $message;
            }
        }

        return $messages;
    }
}
