<?php

namespace App\Controller;

use App\Entity\Quiz;
use App\Entity\QuizDirectMessage;
use App\Entity\QuizQuestion;
use App\Entity\QuizResult;
use App\Form\QuizType;
use App\Repository\QuizDirectMessageRepository;
use App\Repository\QuizRepository;
use App\Repository\QuizResultRepository;
use App\Repository\UserRepository;
use App\Service\BookService;
use App\Service\GiphyService;
use App\Service\PredictiveAnalysisService;
use App\Service\QuizInsightService;
use App\Service\SudokuService;
use App\Service\StreakService;
use App\Service\BookRecommendationService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Validator\Constraints\NotBlank;

#[Route('/frontoffice/journal-quiz/quizzes')]
class QuizController extends AbstractController
{
    #[Route('', name: 'front_quiz_index', methods: ['GET'])]
    public function index(Request $request, QuizRepository $quizRepository, QuizInsightService $quizInsightService): Response
    {
        if ($guard = $this->requireFrontUser($request)) {
            return $guard;
        }

        $search = trim($request->query->getString('search'));
        $sort = $request->query->getString('sort');
        $sort = in_array($sort, ['newest', 'oldest', 'az', 'za'], true) ? $sort : 'newest';
        $isTherapist = $this->isTherapist($request);

        $quizzes = $quizRepository->findForIndex($search ?: null, $sort);
        $quizSummaries = [];
        if ($isTherapist) {
            foreach ($quizzes as $quiz) {
                $quizId = $quiz->getId();
                if ($quizId === null) {
                    continue;
                }

                $quizSummaries[$quizId] = $quizInsightService->summarizeQuizResults($quiz);
            }
        }

        if ($request->isXmlHttpRequest()) {
            return new Response($this->renderView('front_office/quiz/_results.html.twig', [
                'quizzes' => $quizzes,
                'isTherapist' => $isTherapist,
                'quizSummaries' => $quizSummaries,
            ]));
        }

        return $this->render('front_office/quiz/index.html.twig', [
            'quizzes' => $quizzes,
            'searchTerm' => $search,
            'selectedSort' => $sort,
            'isTherapist' => $isTherapist,
            'quizSummaries' => $quizSummaries,
        ]);
    }

    #[Route('/new', name: 'front_quiz_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $entityManager): Response
    {
        if ($guard = $this->requireFrontUser($request)) {
            return $guard;
        }

        if (!$this->isTherapist($request)) {
            $this->addFlash('error', 'Only therapists can create quizzes.');
            return $this->redirectToRoute('front_quiz_index');
        }

        $quiz = new Quiz();
        $quiz->setCreatedAt(new \DateTimeImmutable());
        $quiz->addQuestion(new QuizQuestion());
        $form = $this->createForm(QuizType::class, $quiz);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($quiz);
            $entityManager->flush();

            $this->addFlash('success', 'Quiz created successfully.');

            return $this->redirectToRoute('front_quiz_index');
        }

        return $this->render('front_office/quiz/new.html.twig', [
            'form' => $form->createView(),
        ]);
    }

    #[Route('/{id}/edit', name: 'front_quiz_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, Quiz $quiz, EntityManagerInterface $entityManager): Response
    {
        if ($guard = $this->requireFrontUser($request)) {
            return $guard;
        }

        if (!$this->isTherapist($request)) {
            $this->addFlash('error', 'Only therapists can edit quizzes.');
            return $this->redirectToRoute('front_quiz_index');
        }

        $form = $this->createForm(QuizType::class, $quiz);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();

            $this->addFlash('success', 'Quiz updated successfully.');

            return $this->redirectToRoute('front_quiz_index');
        }

        return $this->render('front_office/quiz/edit.html.twig', [
            'quiz' => $quiz,
            'form' => $form->createView(),
        ]);
    }

    #[Route('/{id}/play', name: 'front_quiz_play', methods: ['GET', 'POST'])]
    public function play(
        Request $request,
        Quiz $quiz,
        EntityManagerInterface $entityManager,
        StreakService $streakService,
        UserRepository $userRepository,
        BookRecommendationService $bookRecommendationService
    ): Response {
        if ($guard = $this->requireFrontUser($request)) {
            return $guard;
        }

        $questions = $quiz->getQuestions()->toArray();
        if ([] === $questions) {
            $this->addFlash('error', 'This quiz has no questions yet.');

            return $this->redirectToRoute('front_quiz_index');
        }

        $builder = $this->createFormBuilder(null, ['method' => 'POST']);
        $builder->add('player_name', TextType::class, [
            'required' => false,
            'label' => 'Player name',
            'attr' => ['placeholder' => 'Optional name'],
        ]);

        foreach ($questions as $question) {
            if (null === $question->getId()) {
                continue;
            }

            $builder->add('question_' . $question->getId(), ChoiceType::class, [
                'mapped' => false,
                'expanded' => true,
                'multiple' => false,
                'label' => $question->getQuestion(),
                'choices' => [
                    'A. ' . $question->getOptionA() => 'A',
                    'B. ' . $question->getOptionB() => 'B',
                    'C. ' . $question->getOptionC() => 'C',
                    'D. ' . $question->getOptionD() => 'D',
                ],
                'constraints' => [
                    new NotBlank(message: 'Please select an answer.'),
                ],
            ]);
        }

        $form = $builder->getForm();
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $score = 0;

            foreach ($questions as $question) {
                if (null === $question->getId()) {
                    continue;
                }

                $selected = (string) $form->get('question_' . $question->getId())->getData();
                if (0 === strcasecmp($selected, 'A')) {
                    ++$score;
                }
            }

            $result = (new QuizResult())
                ->setQuiz($quiz)
                ->setPlayerName($form->get('player_name')->getData() ?: null)
                ->setScore($score)
                ->setTotalQuestions(count($questions))
                ->setCompletedAt(new \DateTimeImmutable());

            $user = $userRepository->find((int) $request->getSession()->get('user_id'));
            if ($user) {
                $result->setUser($user);
                if ($result->getPlayerName() === null || trim((string) $result->getPlayerName()) === '') {
                    $result->setPlayerName($user->getName());
                }
            }

            // Determine and set reflection label instead of just score
            $reflectionLabel = $bookRecommendationService->determineReflectionLabel($result);
            $result->setReflectionLabel($reflectionLabel);

            $entityManager->persist($result);
            $entityManager->flush();

            // Generate book recommendations based on reflection label
            $books = $bookRecommendationService->generateRecommendations($result, $quiz);

            // Record quiz streak activity
            if ($user) {
                $streakService->recordQuizActivity($user);
                $streaks = $streakService->getUserStreaks($user);
                if ($streaks['quiz'] && $streaks['quiz']->getCurrentStreak() > 0) {
                    $streak = $streaks['quiz']->getCurrentStreak();
                    if ($streak === 1) {
                        $this->addFlash('streak_info', "🎯 Streak started!");
                    } elseif ($streak === 7) {
                        $this->addFlash('streak_milestone', "🔥 " . $streak . "/7 streak! You reached the goal!");
                    } else {
                        $this->addFlash('streak_success', "✨ " . $streak . "/7 streak!");
                    }
                }
            }

            $this->addFlash('success', 'Quiz finished. ' . count($books) . ' book recommendations generated!');

            return $this->redirectToRoute('front_quiz_result', ['id' => $result->getId()]);
        }

        return $this->render('front_office/quiz/play.html.twig', [
            'quiz' => $quiz,
            'form' => $form->createView(),
        ]);
    }

    #[Route('/result/{id}', name: 'front_quiz_result', methods: ['GET'])]
    public function result(
        Request $request,
        QuizResult $result,
        BookRecommendationService $bookRecommendationService,
        PredictiveAnalysisService $predictiveAnalysis
    ): Response {
        if ($guard = $this->requireFrontUser($request)) {
            return $guard;
        }

        $quiz = $result->getQuiz();
        $books = [];

        // Get books recommended for this result
        if ($quiz !== null && $result->getReflectionLabel()) {
            $quizBooks = $bookRecommendationService->getQuizBooks($quiz);
            $books = array_map(fn($qb) => $qb->getBook(), $quizBooks);
        }

        $predictions = [];
        $predictionInsights = [];
        $user = $result->getUser();
        if ($user !== null) {
            $predictions = $predictiveAnalysis->predictEmotions($user, 5);
            $predictionInsights = $predictiveAnalysis->getPredictionInsights($user);
        }

        return $this->render('front_office/quiz/result.html.twig', [
            'result' => $result,
            'quiz' => $quiz,
            'book' => $books[0] ?? null,
            'predictions' => $predictions,
            'predictionInsights' => $predictionInsights,
        ]);
    }

    #[Route('/{id}/discussions', name: 'front_quiz_discussions', methods: ['GET'])]
    public function discussions(
        Request $request,
        Quiz $quiz,
        QuizResultRepository $quizResultRepository
    ): Response {
        if ($guard = $this->requireFrontUser($request)) {
            return $guard;
        }

        $currentUserId = (int) $request->getSession()->get('user_id');
        $participantResults = $quizResultRepository->findDistinctParticipantsForQuiz((int) $quiz->getId(), $currentUserId);
        $participants = [];
        $seenUserIds = [];

        foreach ($participantResults as $result) {
            $participant = $result->getUser();
            $participantId = $participant?->getId();

            if ($participant === null || $participantId === null || isset($seenUserIds[$participantId])) {
                continue;
            }

            $seenUserIds[$participantId] = true;
            $participants[] = [
                'user' => $participant,
                'playerName' => $result->getPlayerName() ?: $participant->getName(),
                'completedAt' => $result->getCompletedAt(),
                'score' => $result->getScore(),
                'totalQuestions' => $result->getTotalQuestions(),
            ];
        }

        return $this->render('front_office/quiz/discussions.html.twig', [
            'quiz' => $quiz,
            'participants' => $participants,
        ]);
    }

    #[Route('/{id}/chat/{user}', name: 'front_quiz_dm', methods: ['GET', 'POST'])]
    public function directMessage(
        Request $request,
        Quiz $quiz,
        \App\Entity\User $user,
        UserRepository $userRepository,
        QuizResultRepository $quizResultRepository,
        QuizDirectMessageRepository $messageRepository,
        EntityManagerInterface $entityManager
    ): Response {
        if ($guard = $this->requireFrontUser($request)) {
            return $guard;
        }

        $currentUser = $userRepository->find((int) $request->getSession()->get('user_id'));
        if ($currentUser === null) {
            return $this->redirectToRoute('login');
        }

        if ($currentUser->getId() === $user->getId()) {
            $this->addFlash('error', 'You cannot open a DM with yourself.');

            return $this->redirectToRoute('front_quiz_discussions', ['id' => $quiz->getId()]);
        }

        $allowedParticipantIds = [];
        foreach ($quizResultRepository->findDistinctParticipantsForQuiz((int) $quiz->getId()) as $result) {
            $participantId = $result->getUser()?->getId();
            if ($participantId !== null) {
                $allowedParticipantIds[$participantId] = true;
            }
        }

        if (!isset($allowedParticipantIds[$user->getId() ?? 0]) || !isset($allowedParticipantIds[$currentUser->getId() ?? 0])) {
            $this->addFlash('error', 'Both people must have taken this quiz before using quiz DMs.');

            return $this->redirectToRoute('front_quiz_discussions', ['id' => $quiz->getId()]);
        }

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('quiz_dm_' . $quiz->getId() . '_' . $user->getId(), (string) $request->request->get('_token'))) {
                $this->addFlash('error', 'Invalid message submission.');

                return $this->redirectToRoute('front_quiz_dm', ['id' => $quiz->getId(), 'user' => $user->getId()]);
            }

            $content = trim($request->request->getString('message'));
            $gifUrl = trim($request->request->getString('gif_url'));

            if ($content !== '' || $gifUrl !== '') {
                [$participantOne, $participantTwo] = $messageRepository->normalizeParticipants($currentUser, $user);

                $message = (new QuizDirectMessage())
                    ->setQuiz($quiz)
                    ->setParticipantOne($participantOne)
                    ->setParticipantTwo($participantTwo)
                    ->setSender($currentUser)
                    ->setMessage($content)
                    ->setGifUrl($gifUrl !== '' ? $gifUrl : null);

                $entityManager->persist($message);
                $entityManager->flush();
            }

            return $this->redirectToRoute('front_quiz_dm', ['id' => $quiz->getId(), 'user' => $user->getId()]);
        }

        return $this->render('front_office/quiz/thread-detail.html.twig', [
            'quiz' => $quiz,
            'partner' => $user,
            'messages' => $messageRepository->findConversation($quiz, $currentUser, $user),
        ]);
    }

    #[Route('/{id}/chat/{user}/message/{messageId}/delete', name: 'front_quiz_dm_delete_message', methods: ['POST'])]
    public function deleteDirectMessage(
        Request $request,
        Quiz $quiz,
        \App\Entity\User $user,
        int $messageId,
        UserRepository $userRepository,
        QuizResultRepository $quizResultRepository,
        QuizDirectMessageRepository $messageRepository,
        EntityManagerInterface $entityManager
    ): Response {
        if ($guard = $this->requireFrontUser($request)) {
            return $guard;
        }

        $currentUser = $userRepository->find((int) $request->getSession()->get('user_id'));
        if ($currentUser === null) {
            return $this->redirectToRoute('login');
        }

        if (!$this->isCsrfTokenValid('quiz_dm_delete_' . $messageId, (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Invalid delete request.');

            return $this->redirectToRoute('front_quiz_dm', ['id' => $quiz->getId(), 'user' => $user->getId()]);
        }

        $allowedParticipantIds = [];
        foreach ($quizResultRepository->findDistinctParticipantsForQuiz((int) $quiz->getId()) as $result) {
            $participantId = $result->getUser()?->getId();
            if ($participantId !== null) {
                $allowedParticipantIds[$participantId] = true;
            }
        }

        if (!isset($allowedParticipantIds[$user->getId() ?? 0]) || !isset($allowedParticipantIds[$currentUser->getId() ?? 0])) {
            $this->addFlash('error', 'Both people must have taken this quiz before using quiz DMs.');

            return $this->redirectToRoute('front_quiz_discussions', ['id' => $quiz->getId()]);
        }

        $message = $messageRepository->find($messageId);
        if (!$message instanceof QuizDirectMessage || $message->getQuiz()?->getId() !== $quiz->getId()) {
            $this->addFlash('error', 'Message not found.');

            return $this->redirectToRoute('front_quiz_dm', ['id' => $quiz->getId(), 'user' => $user->getId()]);
        }

        if ($message->getSender()?->getId() !== $currentUser->getId()) {
            $this->addFlash('error', 'You can only delete your own messages.');

            return $this->redirectToRoute('front_quiz_dm', ['id' => $quiz->getId(), 'user' => $user->getId()]);
        }

        $entityManager->remove($message);
        $entityManager->flush();

        $this->addFlash('success', 'Message deleted.');

        return $this->redirectToRoute('front_quiz_dm', ['id' => $quiz->getId(), 'user' => $user->getId()]);
    }

    #[Route('/{id}/chat/{user}/sudoku', name: 'front_quiz_dm_sudoku', methods: ['GET'])]
    public function sudokuGame(
        Request $request,
        Quiz $quiz,
        \App\Entity\User $user,
        UserRepository $userRepository,
        QuizResultRepository $quizResultRepository,
        SudokuService $sudokuService
    ): JsonResponse {
        if ($guard = $this->requireFrontUser($request)) {
            return new JsonResponse(['error' => 'Unauthorized'], 403);
        }

        $currentUser = $userRepository->find((int) $request->getSession()->get('user_id'));
        if ($currentUser === null) {
            return new JsonResponse(['error' => 'Unauthorized'], 403);
        }

        $allowedParticipantIds = [];
        foreach ($quizResultRepository->findDistinctParticipantsForQuiz((int) $quiz->getId()) as $result) {
            $participantId = $result->getUser()?->getId();
            if ($participantId !== null) {
                $allowedParticipantIds[$participantId] = true;
            }
        }

        if (!isset($allowedParticipantIds[$user->getId() ?? 0]) || !isset($allowedParticipantIds[$currentUser->getId() ?? 0])) {
            return new JsonResponse(['error' => 'Both people must have taken this quiz before using quiz DMs.'], 403);
        }

        try {
            $puzzle = $sudokuService->generatePuzzle();

            return new JsonResponse([
                'difficulty' => $puzzle['difficulty'],
                'grid' => $puzzle['grid'],
                'solution' => $puzzle['solution'],
            ]);
        } catch (\Throwable $e) {
            return new JsonResponse(['error' => 'Could not load Sudoku right now.'], 502);
        }
    }

    #[Route('/{id}/chat/{user}/gif-search', name: 'front_quiz_dm_gif_search', methods: ['GET'])]
    public function searchGifs(
        Request $request,
        Quiz $quiz,
        \App\Entity\User $user,
        UserRepository $userRepository,
        QuizResultRepository $quizResultRepository,
        GiphyService $giphyService
    ): JsonResponse {
        if ($guard = $this->requireFrontUser($request)) {
            return new JsonResponse(['error' => 'Unauthorized'], 403);
        }

        $currentUser = $userRepository->find((int) $request->getSession()->get('user_id'));
        if ($currentUser === null) {
            return new JsonResponse(['error' => 'Unauthorized'], 403);
        }

        $allowedParticipantIds = [];
        foreach ($quizResultRepository->findDistinctParticipantsForQuiz((int) $quiz->getId()) as $result) {
            $participantId = $result->getUser()?->getId();
            if ($participantId !== null) {
                $allowedParticipantIds[$participantId] = true;
            }
        }

        if (!isset($allowedParticipantIds[$user->getId() ?? 0]) || !isset($allowedParticipantIds[$currentUser->getId() ?? 0])) {
            return new JsonResponse(['error' => 'Both people must have taken this quiz before using quiz DMs.'], 403);
        }

        $query = trim($request->query->getString('q'));
        if ($query === '') {
            return new JsonResponse(['results' => []]);
        }

        try {
            return new JsonResponse([
                'results' => $giphyService->search($query),
            ]);
        } catch (\Throwable $e) {
            return new JsonResponse(['error' => 'Could not load GIFs right now.'], 502);
        }
    }

    #[Route('/{id}/delete', name: 'front_quiz_delete', methods: ['POST'])]
    public function delete(Request $request, Quiz $quiz, EntityManagerInterface $entityManager): Response
    {
        if ($guard = $this->requireFrontUser($request)) {
            return $guard;
        }

        if (!$this->isTherapist($request)) {
            $this->addFlash('error', 'Only therapists can delete quizzes.');
            return $this->redirectToRoute('front_quiz_index');
        }

        if ($this->isCsrfTokenValid('delete_quiz_' . $quiz->getId(), (string) $request->request->get('_token'))) {
            $entityManager->remove($quiz);
            $entityManager->flush();

            $this->addFlash('success', 'Quiz deleted successfully.');
        } else {
            $this->addFlash('error', 'Invalid delete request.');
        }

        return $this->redirectToRoute('front_quiz_index');
    }

    #[Route('/{id}/toggle-pin', name: 'front_quiz_toggle_pin', methods: ['POST'])]
    public function togglePin(Request $request, Quiz $quiz, EntityManagerInterface $entityManager): Response
    {
        if ($guard = $this->requireFrontUser($request)) {
            return $guard;
        }

        if (!$this->isCsrfTokenValid('pin_quiz_' . $quiz->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Invalid request.');
            return $this->redirectToRoute('front_quiz_index');
        }

        if ($quiz->isPinned()) {
            $quiz->setPinned(false);
            $quiz->setPinnedAt(null);
            $this->addFlash('success', 'Quiz unpinned.');
        } else {
            $quiz->setPinned(true);
            $quiz->setPinnedAt(new \DateTimeImmutable());
            $this->addFlash('success', 'Quiz pinned.');
        }

        $entityManager->flush();

        return $this->redirectToRoute('front_quiz_index');
    }

    #[Route('/suggest-books', name: 'front_quiz_suggest_books', methods: ['POST'])]
    public function suggestBooks(Request $request, BookService $bookService): JsonResponse
    {
        if ($guard = $this->requireFrontUser($request)) {
            return new JsonResponse(['error' => 'Unauthorized'], 403);
        }

        if (!$this->isTherapist($request)) {
            return new JsonResponse(['error' => 'Only therapists can get book suggestions'], 403);
        }

        $data = json_decode($request->getContent(), true);
        $title = trim($data['title'] ?? '');
        $topic = trim($data['topic'] ?? '');

        if (empty($title) && empty($topic)) {
            return new JsonResponse(['error' => 'Title or topic is required'], 400);
        }

        // Create search query from title or topic
        $query = !empty($topic) ? $topic : $title;
        $query .= ' self-help';  // Add context to find relevant books

        try {
            $books = $bookService->getBooksByCategory($query);
            return new JsonResponse(['success' => true, 'books' => $books]);
        } catch (\Exception $e) {
            return new JsonResponse(['error' => $e->getMessage()], 500);
        }
    }

    #[Route('/predictive-analysis', name: 'front_quiz_predictive_analysis', methods: ['GET'])]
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
}
