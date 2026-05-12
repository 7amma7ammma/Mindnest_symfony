<?php

namespace App\Controller;

use App\Entity\Journal;
use App\Entity\JournalChatMessage;
use App\Form\JournalType;
use App\Repository\JournalChatMessageRepository;
use App\Repository\JournalRepository;
use App\Repository\QuizRepository;
use App\Repository\UserRepository;
use App\Service\CrisisSupportService;
use App\Service\JournalInsightsMailerService;
use App\Service\AIJournalAnalysisService;
use App\Service\MoodAnalyzerService;
use App\Service\PredictiveAnalysisService;
use App\Service\QuizInsightService;
use App\Service\StreakService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/frontoffice/journal-quiz/journals')]
class JournalController extends AbstractController
{
    #[Route('', name: 'front_journal_index', methods: ['GET'])]
    public function index(Request $request, JournalRepository $journalRepository, UserRepository $userRepository): Response
    {
        if ($guard = $this->requireFrontUser($request)) {
            return $guard;
        }

        $user = $userRepository->find((int) $request->getSession()->get('user_id'));
        $isTherapist = (string) $request->getSession()->get('user_role', '') === 'THERAPIST';
        $journalOwner = $isTherapist ? null : $user;
        $search = trim($request->query->getString('search'));
        $sort = $request->query->getString('sort');
        $sort = in_array($sort, ['newest', 'oldest', 'az', 'za'], true) ? $sort : 'newest';

        // Get calendar data for current month
        $currentDate = new \DateTimeImmutable();
        $journalDates = $journalRepository->getJournalDatesForMonth($currentDate, $journalOwner);
        $journals = $journalRepository->findFiltered($search ?: null, $sort, $journalOwner);

        if ($request->isXmlHttpRequest()) {
            return new Response($this->renderView('front_office/journal/_results.html.twig', [
                'journals' => $journals,
                'isTherapist' => $isTherapist,
            ]));
        }

        return $this->render('front_office/journal/index.html.twig', [
            'journals' => $journals,
            'searchTerm' => $search,
            'selectedSort' => $sort,
            'moodBreakdown' => $journalRepository->getMoodBreakdown($journalOwner),
            'currentDate' => $currentDate,
            'journalDates' => $journalDates,
            'isTherapist' => $isTherapist,
        ]);
    }

    #[Route('/autocomplete', name: 'front_journal_autocomplete', methods: ['GET'])]
    public function autocomplete(Request $request, JournalRepository $journalRepository, UserRepository $userRepository): JsonResponse
    {
        if ($guard = $this->requireFrontUser($request)) {
            return new JsonResponse([], 403);
        }

        $query = trim($request->query->getString('q', ''));
        
        if (strlen($query) < 2) {
            return new JsonResponse([]);
        }

        // Get suggestions from journal entries
        $isTherapist = (string) $request->getSession()->get('user_role', '') === 'THERAPIST';
        $user = $isTherapist ? null : $userRepository->find((int) $request->getSession()->get('user_id'));
        $suggestions = $journalRepository->findSuggestions($query, $user);
        
        return new JsonResponse($suggestions);
    }

    #[Route('/community', name: 'front_journal_community', methods: ['GET', 'POST'])]
    public function community(
        Request $request,
        JournalChatMessageRepository $chatRepository,
        EntityManagerInterface $entityManager
    ): Response {
        if ($guard = $this->requireFrontUser($request)) {
            return $guard;
        }

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('journal_chat_message', (string) $request->request->get('_token'))) {
                $this->addFlash('error', 'Invalid chat submission.');

                return $this->redirectToRoute('front_journal_community');
            }

            $messageText = trim($request->request->getString('message'));
            if ($messageText === '') {
                $this->addFlash('error', 'Write a message before posting.');

                return $this->redirectToRoute('front_journal_community');
            }

            $message = (new JournalChatMessage())
                ->setUserId((int) $request->getSession()->get('user_id'))
                ->setAuthorName((string) $request->getSession()->get('user_name', 'Community member'))
                ->setMessage($messageText);

            $entityManager->persist($message);
            $entityManager->flush();

            return $this->redirectToRoute('front_journal_community');
        }

        return $this->render('front_office/journal/community.html.twig', [
            'messages' => array_reverse($chatRepository->findRecent(80)),
        ]);
    }

    #[Route('/new', name: 'front_journal_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $entityManager, CrisisSupportService $crisisSupport, StreakService $streakService, UserRepository $userRepository): Response
    {
        if ($guard = $this->requireFrontUser($request)) {
            return $guard;
        }

        if ($this->isTherapist($request)) {
            $this->addFlash('error', 'Therapists can only view journal entries.');

            return $this->redirectToRoute('front_journal_index');
        }

        $journal = new Journal();
        $journal->setDate(new \DateTimeImmutable());
        $form = $this->createForm(JournalType::class, $journal);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            // Set the user on the journal entry
            $user = $userRepository->find((int) $request->getSession()->get('user_id'));
            if ($user) {
                $journal->setUser($user);
            }
            
            $entityManager->persist($journal);
            $entityManager->flush();

            // Record streak activity for both real date and journal date
            $user = $userRepository->find((int) $request->getSession()->get('user_id'));
            if ($user) {
                // Record for journal's set date
                $streakService->recordJournalActivity($user, $journal->getDate());
                
                // Also record for today's real date if it's different
                $today = new \DateTimeImmutable();
                $journalDate = $journal->getDate();
                if ($journalDate instanceof \DateTimeInterface && $today->format('Y-m-d') !== $journalDate->format('Y-m-d')) {
                    $streakService->recordJournalActivity($user, $today);
                }
                
                $streaks = $streakService->getUserStreaks($user);
                if ($streaks['journal'] && $streaks['journal']->getCurrentStreak() > 0) {
                    $streak = $streaks['journal']->getCurrentStreak();
                    if ($streak === 1) {
                        $this->addFlash('streak_info', "🎯 Streak started!");
                    } elseif ($streak === 7) {
                        $this->addFlash('streak_milestone', "🔥 " . $streak . "/7 streak! You reached the goal!");
                    } else {
                        $this->addFlash('streak_success', "✨ " . $streak . "/7 streak!");
                    }
                }
            }

            $this->addFlash('success', 'Journal entry created successfully.');
            $this->addCrisisFlash($journal, $crisisSupport);

            return $this->redirectToRoute('front_journal_index');
        }

        return $this->render('front_office/journal/new.html.twig', [
            'form' => $form->createView(),
        ]);
    }

    #[Route('/{id}/edit', name: 'front_journal_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, Journal $journal, EntityManagerInterface $entityManager, CrisisSupportService $crisisSupport, StreakService $streakService, UserRepository $userRepository): Response
    {
        if ($guard = $this->requireFrontUser($request)) {
            return $guard;
        }

        if ($this->isTherapist($request)) {
            $this->addFlash('error', 'Therapists can only view journal entries.');

            return $this->redirectToRoute('front_journal_index');
        }

        if ($guard = $this->guardJournalAccess($request, $journal, $userRepository)) {
            return $guard;
        }

        $form = $this->createForm(JournalType::class, $journal);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();

            // Record streak activity on edit (optional - remove if you only want on creation)
            $user = $userRepository->find((int) $request->getSession()->get('user_id'));
            if ($user) {
                // Record for journal's set date
                $streakService->recordJournalActivity($user, $journal->getDate());
                
                // Also record for today's real date if it's different
                $today = new \DateTimeImmutable();
                $journalDate = $journal->getDate();
                if ($journalDate instanceof \DateTimeInterface && $today->format('Y-m-d') !== $journalDate->format('Y-m-d')) {
                    $streakService->recordJournalActivity($user, $today);
                }
                
                $streaks = $streakService->getUserStreaks($user);
                if ($streaks['journal'] && $streaks['journal']->getCurrentStreak() > 0) {
                    $streak = $streaks['journal']->getCurrentStreak();
                    if ($streak === 1) {
                        $this->addFlash('streak_info', "🎯 Streak started!");
                    } elseif ($streak === 7) {
                        $this->addFlash('streak_milestone', "🔥 " . $streak . "/7 streak! You reached the goal!");
                    } else {
                        $this->addFlash('streak_success', "✨ " . $streak . "/7 streak!");
                    }
                }
            }

            $this->addFlash('success', 'Journal entry updated successfully.');
            $this->addCrisisFlash($journal, $crisisSupport);

            return $this->redirectToRoute('front_journal_index');
        }

        return $this->render('front_office/journal/edit.html.twig', [
            'journal' => $journal,
            'form' => $form->createView(),
        ]);
    }

    #[Route('/{id}/delete', name: 'front_journal_delete', methods: ['POST'])]
    public function delete(Request $request, Journal $journal, EntityManagerInterface $entityManager): Response
    {
        if ($guard = $this->requireFrontUser($request)) {
            return $guard;
        }

        if ($this->isTherapist($request)) {
            $this->addFlash('error', 'Therapists can only view journal entries.');

            return $this->redirectToRoute('front_journal_index');
        }

        $ownerId = $journal->getUser()?->getId();
        $currentUserId = (int) $request->getSession()->get('user_id');
        $role = (string) $request->getSession()->get('user_role', '');
        if ($role !== 'THERAPIST' && $ownerId !== null && $ownerId !== $currentUserId) {
            $this->addFlash('error', 'You cannot delete this journal entry.');

            return $this->redirectToRoute('front_journal_index');
        }

        if ($this->isCsrfTokenValid('delete_journal_' . $journal->getId(), (string) $request->request->get('_token'))) {
            $entityManager->remove($journal);
            $entityManager->flush();

            $this->addFlash('success', 'Journal entry deleted successfully.');
        } else {
            $this->addFlash('error', 'Invalid delete request.');
        }

        return $this->redirectToRoute('front_journal_index');
    }

    #[Route('/{id}/analyze-mood', name: 'front_journal_analyze_mood', methods: ['POST'])]
    public function analyzeMood(
        Request $request,
        Journal $journal,
        MoodAnalyzerService $moodAnalyzer,
        CrisisSupportService $crisisSupport,
        QuizRepository $quizRepository,
        QuizInsightService $quizInsightService,
        JournalInsightsMailerService $journalInsightsMailer,
        UserRepository $userRepository,
        ParameterBagInterface $params
    ): JsonResponse
    {
        if ($guard = $this->requireFrontUser($request)) {
            return new JsonResponse(['error' => 'Unauthorized'], 403);
        }

        if ($this->isTherapist($request)) {
            return new JsonResponse(['error' => 'Therapists can only view journal entries.'], 403);
        }

        if ($guard = $this->guardJournalAccess($request, $journal, $userRepository)) {
            return new JsonResponse(['error' => 'Forbidden'], 403);
        }

        $content = $journal->getContent() ?? '';
        $title = $journal->getTitle() ?? 'Untitled Entry';
        
        if (empty($content)) {
            return new JsonResponse(['error' => 'Journal content is empty'], 400);
        }

        $requestData = json_decode($request->getContent(), true);
        $sendInsightsEmailInput = is_array($requestData) && array_key_exists('sendInsightsEmail', $requestData)
            ? $requestData['sendInsightsEmail']
            : false;
        $sendInsightsEmail = is_array($requestData)
            && filter_var(
                is_scalar($sendInsightsEmailInput) || $sendInsightsEmailInput === null
                    ? $sendInsightsEmailInput
                    : false,
                FILTER_VALIDATE_BOOLEAN
            );

        try {
            $analysis = $moodAnalyzer->analyzeMoodData($content, $title);
            $crisis = $crisisSupport->analyze($content);
            $suggestedQuizzes = $quizInsightService->recommendForMood(
                $analysis['mood'],
                array_values($analysis['emotions']),
                $quizRepository->findForIndex(null, 'newest')
            );

            $emailResult = [
                'requested' => $sendInsightsEmail,
                'sent' => false,
                'message' => null,
            ];

            if ($sendInsightsEmail) {
                $user = $userRepository->find((int) $request->getSession()->get('user_id'));
                if ($user === null) {
                    $emailResult['message'] = 'User account not found. Could not send email insights.';
                } else {
                    try {
                        $overrideRecipientValue = $params->get('journal_insights_recipient_override_email');
                        $overrideRecipient = is_string($overrideRecipientValue) ? trim($overrideRecipientValue) : '';
                        $recipientEmail = $overrideRecipient !== '' ? $overrideRecipient : $user->getEmail();

                        $journalInsightsMailer->sendInsightsPdf($recipientEmail, $user->getName(), $journal, $analysis);
                        $emailResult['sent'] = true;
                        #$emailResult['message'] = 'Personalized PDF insights sent to ' . $recipientEmail;
                    } catch (\Throwable $e) {
                        $emailResult['sent'] = false;
                        $emailResult['message'] = 'Could not send the PDF email: ' . $e->getMessage();
                    }
                }
            }

            return new JsonResponse([
                'success' => true,
                'journalId' => $journal->getId(),
                'analysis' => $analysis['report'],
                'mood' => $analysis['mood'],
                'happiness' => $analysis['happiness'],
                'emotions' => $analysis['emotions'],
                'aiAnalysis' => $analysis['aiAnalysis'],
                'triggers' => $analysis['triggers'],
                'insights' => $analysis['insights'],
                'recommendation' => $analysis['recommendation'],
                'isUrgent' => $analysis['isUrgent'],
                'crisis' => $crisis,
                'suggestedQuizzes' => $suggestedQuizzes,
                'emailInsights' => $emailResult,
            ]);
        } catch (\Throwable $e) {
            return new JsonResponse(['error' => $e->getMessage()], 500);
        }
    }

    #[Route('/{id}/email-insights', name: 'front_journal_email_insights', methods: ['POST'])]
    public function emailInsights(
        Request $request,
        Journal $journal,
        MoodAnalyzerService $moodAnalyzer,
        JournalInsightsMailerService $journalInsightsMailer,
        UserRepository $userRepository,
        ParameterBagInterface $params
    ): JsonResponse {
        if ($guard = $this->requireFrontUser($request)) {
            return new JsonResponse(['error' => 'Unauthorized'], 403);
        }

        if ($this->isTherapist($request)) {
            return new JsonResponse(['error' => 'Therapists can only view journal entries.'], 403);
        }

        $user = $userRepository->find((int) $request->getSession()->get('user_id'));
        if ($user === null) {
            return new JsonResponse(['error' => 'User account not found.'], 404);
        }

        $content = trim((string) $journal->getContent());
        if ($content === '') {
            return new JsonResponse(['error' => 'Journal content is empty.'], 400);
        }

        if ($guard = $this->guardJournalAccess($request, $journal, $userRepository)) {
            return new JsonResponse(['error' => 'Forbidden'], 403);
        }

        try {
            $analysis = $moodAnalyzer->analyzeMoodData($content, $journal->getTitle() ?? 'Untitled Entry');
            $overrideRecipientValue = $params->get('journal_insights_recipient_override_email');
            $overrideRecipient = is_string($overrideRecipientValue) ? trim($overrideRecipientValue) : '';
            $recipientEmail = $overrideRecipient !== '' ? $overrideRecipient : $user->getEmail();

            $journalInsightsMailer->sendInsightsPdf($recipientEmail, $user->getName(), $journal, $analysis);

            return new JsonResponse([
                'success' => true,
                #'message' => 'Personalized PDF insights sent to ' . $recipientEmail,
            ]);
        } catch (\RuntimeException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 502);
        } catch (\Throwable $e) {
            return new JsonResponse(['error' => 'Could not generate the PDF insights email.'], 500);
        }
    }

    #[Route('/ai-prompts', name: 'front_journal_ai_prompts', methods: ['GET'])]
    public function aiPrompts(
        Request $request,
        JournalRepository $journalRepository,
        UserRepository $userRepository,
        AIJournalAnalysisService $aiJournalAnalysis
    ): JsonResponse {
        if ($guard = $this->requireFrontUser($request)) {
            return new JsonResponse(['error' => 'Unauthorized'], 403);
        }

        $user = $userRepository->find((int) $request->getSession()->get('user_id'));
        if ($user === null) {
            return new JsonResponse(['error' => 'User account not found.'], 404);
        }

        $journals = $journalRepository->findBy(['user' => $user], ['date' => 'DESC'], 5);
        if ($journals === []) {
            return new JsonResponse(['error' => 'Write at least one journal entry first.'], 400);
        }

        $entries = array_map(static function (Journal $journal): array {
            return [
                'title' => (string) ($journal->getTitle() ?? 'Untitled Entry'),
                'content' => (string) ($journal->getContent() ?? ''),
            ];
        }, $journals);

        return new JsonResponse([
            'success' => true,
            'data' => $aiJournalAnalysis->generateJournalPrompts($entries),
        ]);
    }

    #[Route('/ai-trends', name: 'front_journal_ai_trends', methods: ['GET'])]
    public function aiTrends(
        Request $request,
        JournalRepository $journalRepository,
        UserRepository $userRepository,
        AIJournalAnalysisService $aiJournalAnalysis
    ): JsonResponse {
        if ($guard = $this->requireFrontUser($request)) {
            return new JsonResponse(['error' => 'Unauthorized'], 403);
        }

        $user = $userRepository->find((int) $request->getSession()->get('user_id'));
        if ($user === null) {
            return new JsonResponse(['error' => 'User account not found.'], 404);
        }

        $journals = $journalRepository->findBy(['user' => $user], ['date' => 'DESC'], 8);
        if ($journals === []) {
            return new JsonResponse(['error' => 'Write at least one journal entry first.'], 400);
        }

        $entries = array_map(static function (Journal $journal): array {
            return [
                'title' => (string) ($journal->getTitle() ?? 'Untitled Entry'),
                'content' => (string) ($journal->getContent() ?? ''),
            ];
        }, $journals);

        return new JsonResponse([
            'success' => true,
            'data' => $aiJournalAnalysis->analyzeEmotionalTrends($entries),
        ]);
    }

    #[Route('/predictive-analysis', name: 'front_journal_predictive_analysis', methods: ['GET'])]
    public function predictiveAnalysis(
        Request $request,
        UserRepository $userRepository,
        PredictiveAnalysisService $predictiveAnalysis
    ): JsonResponse {
        if ($guard = $this->requireFrontUser($request)) {
            return new JsonResponse(['error' => 'Unauthorized'], 403);
        }

        $user = $userRepository->find((int) $request->getSession()->get('user_id'));
        if ($user === null) {
            return new JsonResponse(['error' => 'User account not found.'], 404);
        }

        $predictions = $predictiveAnalysis->predictEmotions($user, 7);
        $insights = $predictiveAnalysis->getPredictionInsights($user);

        if ($predictions === []) {
            return new JsonResponse([
                'error' => 'Add a recent journal entry or quiz result before using mood prediction.',
            ], 400);
        }

        return new JsonResponse([
            'success' => true,
            'data' => [
                'predictions' => $predictions,
                'insights' => $insights,
            ],
        ]);
    }

    #[Route('/transcribe-audio', name: 'front_journal_transcribe_audio', methods: ['POST'])]
    public function transcribeAudio(Request $request, \App\Service\TranscriptionService $transcriptionService): JsonResponse
    {
        if ($guard = $this->requireFrontUser($request)) {
            return new JsonResponse(['error' => 'Unauthorized'], 403);
        }

        $audio = $request->files->get('audio');
        if (!$audio instanceof \Symfony\Component\HttpFoundation\File\UploadedFile) {
            return new JsonResponse(['error' => 'No audio file was uploaded.'], 400);
        }

        try {
            $transcript = $transcriptionService->transcribeUploadedAudio($audio);

            return new JsonResponse([
                'success' => true,
                'text' => $transcript,
            ]);
        } catch (\Throwable $e) {
            return new JsonResponse(['error' => $e->getMessage()], 502);
        }
    }

    private function addCrisisFlash(Journal $journal, CrisisSupportService $crisisSupport): void
    {
        $content = $journal->getContent() ?? '';
        if ($content === '') {
            return;
        }

        $crisis = $crisisSupport->analyze($content);
        if (!$crisis['flagged']) {
            return;
        }

        $this->addFlash('crisis_help', $crisis['message']);
    }

    private function requireFrontUser(Request $request): ?Response
    {
        $userId = $request->getSession()->get('user_id');
        $role = (string) $request->getSession()->get('user_role', '');

        if (!$userId) {
            return $this->redirectToRoute('login');
        }

        if ($role === 'ADMIN') {
            return $this->redirectToRoute('back_content_index');
        }

        return null;
    }

    private function isTherapist(Request $request): bool
    {
        $role = (string) $request->getSession()->get('user_role', '');

        return $role === 'THERAPIST';
    }

    private function guardJournalAccess(Request $request, Journal $journal, UserRepository $userRepository): ?Response
    {
        $role = (string) $request->getSession()->get('user_role', '');
        if ($role === 'THERAPIST') {
            return null;
        }

        $currentUser = $userRepository->find((int) $request->getSession()->get('user_id'));
        if ($currentUser === null) {
            return $this->redirectToRoute('login');
        }

        if ($journal->getUser()?->getId() !== $currentUser->getId()) {
            $this->addFlash('error', 'You cannot access this journal entry.');

            return $this->redirectToRoute('front_journal_index');
        }

        return null;
    }
}
