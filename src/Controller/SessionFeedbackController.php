<?php

namespace App\Controller;

use App\Entity\SessionFeedback;
use App\Form\SessionFeedbackType;
use App\Repository\SessionFeedbackRepository;
use App\Repository\TherapySessionRepository;
use App\Service\AI\AiServicesHub;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/frontoffice/feedback')]
class SessionFeedbackController extends AbstractController
{
    public function __construct(
        private readonly AiServicesHub $aiServices,
    ) {}

    // ── Index ────────────────────────────────────────────────────────────────

    #[Route('', name: 'front_feedback_index', methods: ['GET'])]
    public function index(Request $request, SessionFeedbackRepository $feedbacks): Response
    {
        if ($guard = $this->requirePatient($request)) {
            return $guard;
        }
        $patientId = (int) $request->getSession()->get('user_id');

        return $this->render('front_office/session_feedback/index.html.twig', [
            'feedbacks' => $feedbacks->findForPatient($patientId),
            'avgRating' => $feedbacks->getAverageRatingForPatient($patientId),
        ]);
    }

    // ── Therapist view ───────────────────────────────────────────────────────

    #[Route('/therapist', name: 'front_therapist_feedback_index', methods: ['GET'])]
    public function therapistIndex(Request $request, SessionFeedbackRepository $feedbacks): Response
    {
        $userId = $request->getSession()->get('user_id');
        $role   = (string) $request->getSession()->get('user_role', '');

        if (!$userId) {
            return $this->redirectToRoute('login');
        }
        if ($role !== 'THERAPIST') {
            return $this->redirectToRoute('front_session_index');
        }

        return $this->render('front_office/therapist/feedback.html.twig', [
            'feedbacks' => $feedbacks->findForTherapist((int) $userId),
            'avgRating' => $feedbacks->getAverageRatingForTherapist((int) $userId),
        ]);
    }

    // ── New ──────────────────────────────────────────────────────────────────

    #[Route('/new', name: 'front_feedback_new', methods: ['GET', 'POST'])]
    public function new(
        Request $request,
        EntityManagerInterface $entityManager,
        TherapySessionRepository $sessions,
        SessionFeedbackRepository $feedbacks,
    ): Response {
        if ($guard = $this->requirePatient($request)) {
            return $guard;
        }

        $sessions->resolvePassedSessionStatuses();

        $patientId      = (int) $request->getSession()->get('user_id');
        $sessionChoices = $sessions->findForPatientFiltered($patientId, [
            'status' => 'Completed',
            'sort'   => 'date',
            'dir'    => 'DESC',
        ]);

        if ($sessionChoices === []) {
            $this->addFlash('error', 'Feedback becomes available after one of your sessions is marked completed.');
            return $this->redirectToRoute('front_session_index');
        }

        $feedback        = new SessionFeedback();
        $prefillId       = (int) $request->query->get('session', 0);
        $selectedSession = null;

        if ($prefillId > 0) {
            foreach ($sessionChoices as $choice) {
                if ($choice->getId() === $prefillId) {
                    $feedback->setSession($choice);
                    $selectedSession = $choice;
                    break;
                }
            }

            if ($selectedSession === null) {
                $targetSession = $sessions->find($prefillId);
                if ($targetSession?->getPatient()?->getId() === $patientId) {
                    $this->addFlash('error', 'You can leave feedback only on completed sessions.');
                    return $this->redirectToRoute('front_session_show', ['id' => $targetSession->getId()]);
                }
                $this->addFlash('error', 'That session is not available for feedback.');
                return $this->redirectToRoute('front_session_index');
            }

            $existing = $feedbacks->findOneForSessionAndPatient($prefillId, $patientId);
            if ($existing !== null) {
                $this->addFlash('info', 'You already left feedback for that session. You can update it here.');
                return $this->redirectToRoute('front_feedback_edit', ['id' => $existing->getId()]);
            }
        }

        $form = $this->createForm(SessionFeedbackType::class, $feedback, [
            'session_choices' => $sessionChoices,
            'disable_session' => $selectedSession !== null,
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $selectedSession = $feedback->getSession();
            if (
                $selectedSession === null
                || $selectedSession->getPatient()?->getId() !== $patientId
                || $selectedSession->getSessionStatus() !== 'Completed'
            ) {
                $this->addFlash('error', 'Please choose one of your completed sessions before submitting feedback.');
                return $this->redirectToRoute('front_session_index');
            }

            $sessionId = $selectedSession->getId() ?? 0;
            $existing  = $feedbacks->findOneForSessionAndPatient($sessionId, $patientId);
            if ($existing !== null) {
                $this->addFlash('error', 'You already left feedback for that session. You can edit it instead.');
                return $this->redirectToRoute('front_feedback_edit', ['id' => $existing->getId()]);
            }

            $feedback->setPatientId($patientId);
            $entityManager->persist($feedback);
            $entityManager->flush();

            $this->analyseSentiment($feedback, $entityManager);

            $this->addFlash('success', 'Thank you for sharing your feedback.');
            return $this->redirectToRoute('front_session_show', ['id' => $sessionId]);
        }

        return $this->render('front_office/session_feedback/new.html.twig', [
            'form'            => $form->createView(),
            'selectedSession' => $feedback->getSession(),
        ]);
    }

    // ── Edit ─────────────────────────────────────────────────────────────────

    #[Route('/{id}/edit', name: 'front_feedback_edit', methods: ['GET', 'POST'])]
    public function edit(
        Request $request,
        SessionFeedback $feedback,
        EntityManagerInterface $entityManager,
        TherapySessionRepository $sessions,
    ): Response {
        if ($guard = $this->requireOwnedFeedback($request, $feedback)) {
            return $guard;
        }

        $sessions->resolvePassedSessionStatuses();

        if ($feedback->getSession() !== null) {
            $entityManager->refresh($feedback->getSession());
        }

        $sessionId = $feedback->getSession()?->getId();

        if ($feedback->getSession()?->getSessionStatus() !== 'Completed') {
            $this->addFlash('error', 'Feedback can only be edited for completed sessions.');
            if ($sessionId !== null) {
                return $this->redirectToRoute('front_session_show', ['id' => $sessionId]);
            }
            return $this->redirectToRoute('front_session_index');
        }

        $patientId      = (int) $request->getSession()->get('user_id');
        $sessionChoices = $sessions->findForPatientFiltered($patientId, [
            'status' => 'Completed',
            'sort'   => 'date',
            'dir'    => 'DESC',
        ]);

        $form = $this->createForm(SessionFeedbackType::class, $feedback, [
            'session_choices' => $sessionChoices,
            'disable_session' => true,
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->analyseSentiment($feedback, $entityManager);
            $entityManager->flush();
            $this->addFlash('success', 'Feedback updated successfully.');

            if ($sessionId !== null) {
                return $this->redirectToRoute('front_session_show', ['id' => $sessionId]);
            }
            return $this->redirectToRoute('front_session_index');
        }

        return $this->render('front_office/session_feedback/edit.html.twig', [
            'feedback' => $feedback,
            'form'     => $form->createView(),
        ]);
    }

    // ── Delete ───────────────────────────────────────────────────────────────

    #[Route('/{id}/delete', name: 'front_feedback_delete', methods: ['POST'])]
    public function delete(
        Request $request,
        SessionFeedback $feedback,
        EntityManagerInterface $entityManager,
    ): Response {
        if ($guard = $this->requireOwnedFeedback($request, $feedback)) {
            return $guard;
        }

        $sessionId = $feedback->getSession()?->getId();

        if ($this->isCsrfTokenValid('delete_feedback_' . $feedback->getId(), (string) $request->request->get('_token'))) {
            $entityManager->remove($feedback);
            $entityManager->flush();
            $this->addFlash('success', 'Feedback deleted.');
        } else {
            $this->addFlash('error', 'Invalid delete request.');
        }

        if ($sessionId !== null) {
            return $this->redirectToRoute('front_session_show', ['id' => $sessionId]);
        }
        return $this->redirectToRoute('front_session_index');
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    /**
     * Runs sentiment analysis on the feedback comment and persists the result.
     * Fails silently — feedback always saves even if the API is down.
     */
    private function analyseSentiment(SessionFeedback $feedback, EntityManagerInterface $em): void
    {
        if ($feedback->getComment() === null || trim($feedback->getComment()) === '') {
            return;
        }

        $result = $this->aiServices->analyseSentiment($feedback->getComment());
        $feedback->setSentiment($result['sentiment']);
        $feedback->setSentimentScore($result['score']);
        $em->flush();
    }

    private function requirePatient(Request $request): ?Response
    {
        $userId = $request->getSession()->get('user_id');
        $role   = (string) $request->getSession()->get('user_role', '');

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

    private function requireOwnedFeedback(Request $request, SessionFeedback $feedback): ?Response
    {
        if ($guard = $this->requirePatient($request)) {
            return $guard;
        }

        $patientId = (int) $request->getSession()->get('user_id');

        if ($feedback->getPatientId() !== $patientId) {
            $this->addFlash('error', 'You can only manage feedback linked to your own sessions.');
            return $this->redirectToRoute('front_session_index');
        }

        if ($feedback->getSession()?->getPatient()?->getId() !== $patientId) {
            $this->addFlash('error', 'That feedback entry is not linked to one of your sessions.');
            return $this->redirectToRoute('front_session_index');
        }

        return null;
    }
}
