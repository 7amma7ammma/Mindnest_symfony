<?php

namespace App\Controller;

use App\Entity\CoachingAiPlanGenerator;
use App\Entity\CoachingAiPlanSummarizer;
use App\Entity\CoachingAiRecommender;
use App\Entity\CoachNotification;
use App\Entity\CoachingPlan;
use App\Entity\Exercise;
use App\Form\CoachingPlanType;
use App\Form\AiCoachingPlanType;
use App\Form\AiCoachingRecommendationType;
use App\Exception\AiPlanGenerationException;
use App\Repository\CoachingPlanRepository;
use App\Repository\FavoritePlanRepository;
use App\Repository\UserRepository;
use App\Entity\FavoritePlan;
use App\Service\CoachingAdviceService;
use App\Service\CoachingGamificationService;
use App\Service\CoachingMediaHelper;
use App\Service\CoachingQuoteService;
use App\Service\CoachingTranslationService;
use App\Service\ExerciseProgressService;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\File\Exception\FileException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Notifier\Notification\Notification;
use Symfony\Component\Notifier\NotifierInterface;
use Symfony\Component\Notifier\Recipient\Recipient;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\UX\Chartjs\Builder\ChartBuilderInterface;
use Symfony\UX\Chartjs\Model\Chart;

#[Route('/frontoffice/coaching-plans')]
class CoachingPlanController extends AbstractController
{
    #[Route('/language/{lang}', name: 'front_coaching_language', methods: ['GET'])]
    public function language(string $lang, CoachingTranslationService $translationService, Request $request): Response
    {
        $translationService->setCurrentLanguage($lang);
        $request->getSession()->set('coaching_preserve_dynamic_copy_once', true);

        $redirect = (string) $request->query->get('redirect', '');
        if ($redirect !== '') {
            return $this->redirect($redirect);
        }

        return $this->redirectToRoute('front_coaching_plan_index');
    }

    #[Route('', name: 'front_coaching_plan_index', methods: ['GET', 'POST'])]
    public function index(
        CoachingPlanRepository $repository,
        FavoritePlanRepository $favoritePlanRepository,
        UserRepository $users,
        CoachingAdviceService $adviceService,
        CoachingGamificationService $gamificationService,
        CoachingMediaHelper $mediaHelper,
        CoachingQuoteService $quoteService,
        ExerciseProgressService $progressService,
        CoachingAiRecommender $aiRecommender,
        CoachingAiPlanSummarizer $aiPlanSummarizer,
        Request $request
    ): Response {
        if ($guard = $this->requireCoachingViewer($request)) {
            return $guard;
        }

        $session = $request->getSession();
        $coachId = (int) $session->get('user_id');
        $query = mb_strtolower(trim((string) $request->query->get('q', '')));
        $allPlans = $repository->findBy([], ['planId' => 'DESC']);
        $ownerNames = $this->buildOwnerMap($allPlans, $users);

        $visiblePlans = array_values(array_filter($allPlans, static function (CoachingPlan $plan) use ($query, $ownerNames): bool {
            if ($query === '') {
                return true;
            }

            return str_contains(mb_strtolower((string) $plan->getTitle()), $query)
                || str_contains(mb_strtolower((string) $plan->getDescription()), $query)
                || str_contains(mb_strtolower((string) $plan->getGoals()), $query)
                || str_contains(mb_strtolower($ownerNames[$plan->getUserId()] ?? ''), $query);
        }));

        $ownPlans = array_values(array_filter($visiblePlans, static fn (CoachingPlan $plan): bool => $plan->getUserId() === $coachId));
        $otherPlans = array_values(array_filter($visiblePlans, static fn (CoachingPlan $plan): bool => $plan->getUserId() !== $coachId));
        $allOwnPlans = array_values(array_filter($allPlans, static fn (CoachingPlan $plan): bool => $plan->getUserId() === $coachId));
        $allOtherPlans = array_values(array_filter($allPlans, static fn (CoachingPlan $plan): bool => $plan->getUserId() !== $coachId));
        $favoritePlanIds = (string) $request->getSession()->get('user_role') === 'PATIENT'
            ? $favoritePlanRepository->findPlanIdsForUser($coachId)
            : [];
        $favoritePlanLookup = array_fill_keys($favoritePlanIds, true);
        $favoritePlans = array_values(array_filter($visiblePlans, static fn (CoachingPlan $plan): bool => isset($favoritePlanLookup[$plan->getPlanId() ?? 0])));
        $allPlanIds = array_values(array_filter(array_map(static fn (CoachingPlan $plan): ?int => $plan->getPlanId(), $allPlans)));
        $favoriteCounts = $favoritePlanRepository->findFavoriteCountsForPlanIds($allPlanIds);
        $topFavoriteOwnPlans = [];
        $topFavoriteOwnPlanCount = -1;

        foreach ($allOwnPlans as $ownPlan) {
            $ownPlanId = $ownPlan->getPlanId();
            if ($ownPlanId === null) {
                continue;
            }

            $count = $favoriteCounts[$ownPlanId] ?? 0;
            if ($count > $topFavoriteOwnPlanCount) {
                $topFavoriteOwnPlans = [$ownPlan];
                $topFavoriteOwnPlanCount = $count;
            } elseif ($count === $topFavoriteOwnPlanCount) {
                $topFavoriteOwnPlans[] = $ownPlan;
            }
        }

        $allExercises = [];
        foreach ($allPlans as $plan) {
            foreach ($plan->getExercises() as $exercise) {
                $allExercises[] = $exercise;
            }
        }

        $pendingBadgeCelebration = $session->get('pending_coaching_badge_celebration');
        if ($pendingBadgeCelebration !== null) {
            $session->remove('pending_coaching_badge_celebration');
        }

        $quote = $this->resolveStableQuote($request, $quoteService);
        $advice = $this->resolveStableAdvice($request, $adviceService);
        $session->remove('coaching_preserve_dynamic_copy_once');
        $planProgressMap = $progressService->buildPlanProgressMap($allExercises, $coachId);
        $patientReminder = $this->buildPatientReminder(
            $request,
            $visiblePlans,
            $planProgressMap,
            $mediaHelper,
            $ownerNames
        );
        $recommendationForm = null;
        $recommendation = null;
        $recommendedPlan = null;
        $recommendedExercises = [];
        $planSummaries = [];
        $patientRewards = null;

        if ((string) $request->getSession()->get('user_role', '') === 'PATIENT') {
            $patient = $users->find($coachId);
            if ($patient !== null) {
                $patientRewards = $gamificationService->buildOverviewForUser($patient);
            }

            $recommendationForm = $this->createForm(AiCoachingRecommendationType::class, null, [
                'method' => 'GET',
                'csrf_protection' => false,
            ]);
            $recommendationForm->handleRequest($request);

            if ($recommendationForm->isSubmitted() && $recommendationForm->isValid()) {
                $data = $recommendationForm->getData();
                $recommendation = $aiRecommender->recommend((string) ($data['feeling'] ?? ''), $visiblePlans);

                if ($recommendation !== null) {
                    foreach ($visiblePlans as $plan) {
                        if ($plan->getPlanId() === $recommendation['planId']) {
                            $recommendedPlan = $plan;
                            break;
                        }
                    }

                    if ($recommendedPlan !== null) {
                        $exerciseIds = $recommendation['exerciseIds'];
                        foreach ($recommendedPlan->getExercises() as $exercise) {
                            if ($exercise->getExerciseId() !== null && in_array($exercise->getExerciseId(), $exerciseIds, true)) {
                                $recommendedExercises[] = $exercise;
                            }
                        }
                    }
                } else {
                    $this->addFlash('error', 'No recommendation could be generated from the current coaching library yet.');
                }
            }
        }

        $summaryPlanId = max(0, (int) $request->query->get('summaryPlanId', 0));
        if ($summaryPlanId > 0) {
            foreach ($visiblePlans as $visiblePlan) {
                if ($visiblePlan->getPlanId() === $summaryPlanId) {
                    $planSummaries[$summaryPlanId] = $aiPlanSummarizer->summarizePlan($visiblePlan);
                    break;
                }
            }
        }

        return $this->render('front_office/coaching_plan/index.html.twig', [
            'ownPlans' => $ownPlans,
            'otherPlans' => $otherPlans,
            'featuredPlans' => array_slice($allOwnPlans, 0, 5),
            'favoritePlans' => $favoritePlans,
            'favoritePlanIds' => $favoritePlanLookup,
            'favoriteCounts' => $favoriteCounts,
            'topFavoriteOwnPlans' => $topFavoriteOwnPlans,
            'topFavoriteOwnPlanCount' => max(0, $topFavoriteOwnPlanCount),
            'planImages' => $this->buildPlanImageMap($allPlans, $mediaHelper),
            'planProgress' => $planProgressMap,
            'ownerNames' => $ownerNames,
            'patientReminder' => $patientReminder,
            'recommendationForm' => $recommendationForm?->createView(),
            'aiRecommendation' => $recommendation,
            'recommendedPlan' => $recommendedPlan,
            'recommendedExercises' => $recommendedExercises,
            'patientRewards' => $patientRewards,
            'pendingBadgeCelebration' => is_array($pendingBadgeCelebration) ? $pendingBadgeCelebration : null,
            'planSummaries' => $planSummaries,
            'filters' => [
                'q' => $request->query->get('q', ''),
            ],
            'quote' => $quote,
            'advice' => $advice,
            'stats' => [
                'total' => count($allPlans),
                'visible' => count($visiblePlans),
                'ownTotal' => count($allOwnPlans),
                'ownVisible' => count($ownPlans),
                'otherTotal' => count($allOtherPlans),
                'otherVisible' => count($otherPlans),
                'exercises' => array_sum(array_map(static fn (CoachingPlan $plan): int => $plan->getExercises()->count(), $allPlans)),
                'withImages' => count(array_filter($allPlans, static fn (CoachingPlan $plan): bool => $plan->getImageFilename() !== null)),
            ],
        ]);
    }

    #[Route('/badge-celebration/dismiss', name: 'front_coaching_badge_celebration_dismiss', methods: ['POST'])]
    public function dismissBadgeCelebration(Request $request): Response
    {
        if ($guard = $this->requireCoachingViewer($request)) {
            return new JsonResponse(['ok' => false], Response::HTTP_FORBIDDEN);
        }

        if (!$this->isCsrfTokenValid('dismiss_coaching_badge_celebration', (string) $request->request->get('_token'))) {
            return new JsonResponse(['ok' => false], Response::HTTP_BAD_REQUEST);
        }

        $request->getSession()->remove('pending_coaching_badge_celebration');

        if (!$request->headers->has('X-Requested-With')) {
            return $this->redirectToRoute('front_coaching_plan_index');
        }

        return new JsonResponse(['ok' => true]);
    }

    #[Route('/patient-reminder/dismiss', name: 'front_coaching_patient_reminder_dismiss', methods: ['POST'])]
    public function dismissPatientReminder(Request $request): Response
    {
        if ($guard = $this->requireCoachingViewer($request)) {
            return $guard;
        }

        if ((string) $request->getSession()->get('user_role', '') !== 'PATIENT') {
            return $this->redirectToRoute('front_coaching_plan_index');
        }

        if (!$this->isCsrfTokenValid('dismiss_patient_coaching_reminder', (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Invalid reminder request.');

            return $this->redirectToRoute('front_coaching_plan_index');
        }

        $session = $request->getSession();
        $session->set('patient_coaching_reminder_dismissed', true);

        if ($request->headers->has('Turbo-Frame')) {
            return $this->render('front_office/coaching/_patient_reminder.html.twig', [
                'patientReminder' => null,
            ]);
        }

        return $this->redirectToRoute('front_coaching_plan_index');
    }

    #[Route('/new', name: 'front_coaching_plan_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $entityManager): Response
    {
        if ($guard = $this->requireCoach($request)) {
            return $guard;
        }

        $plan = new CoachingPlan();
        $plan->setUserId((int) $request->getSession()->get('user_id'));

        $form = $this->createForm(CoachingPlanType::class, $plan, [
            'user_locked' => true,
            'ui_lang' => $request->getSession()->get('coaching_lang', 'en'),
        ]);
        $form->handleRequest($request);

        $plan->setUserId((int) $request->getSession()->get('user_id'));

        if ($form->isSubmitted() && $form->isValid()) {
            $this->handleImageUpload($form->get('imageFile')->getData(), $plan);
            $entityManager->persist($plan);
            $entityManager->flush();

            $this->addFlash('success', 'Coaching plan created successfully.');

            return $this->redirectToRoute('front_coaching_plan_show', ['planId' => $plan->getPlanId()]);
        }

        return $this->render('front_office/coaching_plan/new.html.twig', [
            'form' => $form->createView(),
        ]);
    }

    #[Route('/generate-ai', name: 'front_coaching_plan_generate_ai', methods: ['GET', 'POST'])]
    public function generateAi(
        Request $request,
        EntityManagerInterface $entityManager,
        CoachingAiPlanGenerator $aiPlanGenerator
    ): Response {
        if ($guard = $this->requireCoach($request)) {
            return $guard;
        }

        $uiLang = (string) $request->getSession()->get('coaching_lang', 'en');
        $form = $this->createForm(AiCoachingPlanType::class, [
            'exerciseCount' => 5,
            'preferredDifficulty' => 'Medium',
        ], [
            'ui_lang' => $uiLang,
            'owner_locked' => true,
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var array{goal:string,preferredDifficulty:string,exerciseCount:int,extraContext:?string} $data */
            $data = $form->getData();

            try {
                $blueprint = $aiPlanGenerator->generateBlueprint(
                    (string) $data['goal'],
                    (string) $data['preferredDifficulty'],
                    (int) $data['exerciseCount'],
                    (string) ($data['extraContext'] ?? '')
                );

                $plan = $aiPlanGenerator->buildPlanEntity($blueprint, (int) $request->getSession()->get('user_id'));
                $entityManager->persist($plan);
                foreach ($plan->getExercises() as $exercise) {
                    $entityManager->persist($exercise);
                }
                $entityManager->flush();

                $this->addFlash(
                    'success',
                    $blueprint['_meta']['source'] === 'openai'
                        ? 'AI coaching plan created successfully.'
                        : 'A fallback coaching plan was created because the AI service was unavailable.'
                );

                return $this->redirectToRoute('front_coaching_plan_show', ['planId' => $plan->getPlanId()]);
            } catch (AiPlanGenerationException $exception) {
                $form->addError(new FormError($exception->getMessage()));
            }
        }

        return $this->render('front_office/coaching_plan/generate_ai.html.twig', [
            'form' => $form->createView(),
        ]);
    }

    #[Route('/{planId}', name: 'front_coaching_plan_show', methods: ['GET'])]
    public function show(
        int $planId,
        CoachingPlanRepository $repository,
        FavoritePlanRepository $favoritePlanRepository,
        UserRepository $users,
        CoachingMediaHelper $mediaHelper,
        ExerciseProgressService $progressService,
        ChartBuilderInterface $chartBuilder,
        CoachingAiPlanSummarizer $aiPlanSummarizer,
        Request $request
    ): Response {
        if ($guard = $this->requireCoachingViewer($request)) {
            return $guard;
        }

        $plan = $repository->find($planId);
        if (!$plan) {
            throw $this->createNotFoundException('Coaching plan not found.');
        }

        $progress = $progressService->buildPlanProgressMap($plan->getExercises()->toArray(), (int) $request->getSession()->get('user_id'));
        $planIdKey = $plan->getPlanId();

        if ($planIdKey !== null && !isset($progress[$planIdKey])) {
            $progress[$planIdKey] = [
                'completed' => 0,
                'total' => $plan->getExercises()->count(),
                'percentage' => 0,
                'statuses' => [],
                'not_started' => 0,
                'in_progress' => 0,
                'skipped' => 0,
            ];
        }

        $chartProgress = $progress[$planIdKey] ?? [
            'completed' => 0,
            'in_progress' => 0,
            'not_started' => 0,
            'skipped' => 0,
            'percentage' => 0,
            'total' => 0,
        ];

        $analyticsChart = $chartBuilder->createChart(Chart::TYPE_DOUGHNUT);
        $analyticsChart->setData([
            'labels' => ['Completed', 'In progress', 'Not started', 'Skipped'],
            'datasets' => [[
                'data' => [
                    (int) $chartProgress['completed'],
                    (int) $chartProgress['in_progress'],
                    (int) $chartProgress['not_started'],
                    (int) $chartProgress['skipped'],
                ],
                'backgroundColor' => ['#17a77a', '#4ea9ff', '#cddfd2', '#f2b25b'],
                'borderColor' => '#ffffff',
                'borderWidth' => 4,
                'hoverOffset' => 0,
            ]],
        ]);
        $analyticsChart->setOptions([
            'responsive' => false,
            'animation' => [
                'duration' => 0,
            ],
            'plugins' => [
                'legend' => [
                    'display' => false,
                ],
                'tooltip' => [
                    'enabled' => true,
                ],
            ],
            'cutout' => '68%',
        ]);

        $aiSummary = null;
        if ($request->query->getBoolean('summarize')) {
            $aiSummary = $aiPlanSummarizer->summarizePlan($plan);
        }

        return $this->render('front_office/coaching_plan/show.html.twig', [
            'plan' => $plan,
            'planImage' => $mediaHelper->resolvePlanFilename($plan->getImagePath()),
            'exerciseImages' => $this->buildExerciseImageMap($plan->getExercises()->toArray(), $mediaHelper),
            'planProgress' => $progress,
            'analyticsChart' => $analyticsChart,
            'favoriteCount' => ($planIdKey !== null ? ($favoritePlanRepository->findFavoriteCountsForPlanIds([$planIdKey])[$planIdKey] ?? 0) : 0),
            'canManagePlan' => $this->canManagePlan($request, $plan),
            'ownerName' => $users->find($plan->getUserId())?->getName() ?? 'Unknown coach',
            'aiSummary' => $aiSummary,
        ]);
    }

    #[Route('/mood-recommendation', name: 'front_coaching_plan_mood_recommendation', methods: ['POST'])]
    public function moodRecommendation(
        CoachingPlanRepository $repository,
        FavoritePlanRepository $favoritePlanRepository,
        UserRepository $users,
        CoachingMediaHelper $mediaHelper,
        ExerciseProgressService $progressService,
        CoachingAiRecommender $aiRecommender,
        Request $request
    ): JsonResponse {
        if ($guard = $this->requireCoachingViewer($request)) {
            return new JsonResponse(['error' => 'Unauthorized'], Response::HTTP_FORBIDDEN);
        }

        if ((string) $request->getSession()->get('user_role', '') !== 'PATIENT') {
            return new JsonResponse(['error' => 'Only patients can use mood analysis.'], Response::HTTP_FORBIDDEN);
        }

        /** @var array<string, mixed>|null $payload */
        $payload = json_decode($request->getContent(), true);
        $detectedMood = trim((string) ($payload['mood'] ?? ''));

        if ($detectedMood === '') {
            return new JsonResponse(['error' => 'No detected mood was provided.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $plans = $repository->findBy([], ['planId' => 'DESC']);
        $coachId = (int) $request->getSession()->get('user_id');
        $ownerNames = $this->buildOwnerMap($plans, $users);
        $planImages = $this->buildPlanImageMap($plans, $mediaHelper);
        $allExercises = [];

        foreach ($plans as $plan) {
            foreach ($plan->getExercises() as $exercise) {
                $allExercises[] = $exercise;
            }
        }

        $planProgressMap = $progressService->buildPlanProgressMap($allExercises, $coachId);
        $recommendation = $aiRecommender->recommend($this->mapMoodToFeeling($detectedMood), $plans);

        if ($recommendation === null) {
            return new JsonResponse(['error' => 'No recommendation could be generated.'], Response::HTTP_NOT_FOUND);
        }

        $recommendedPlan = null;
        foreach ($plans as $plan) {
            if ($plan->getPlanId() === $recommendation['planId']) {
                $recommendedPlan = $plan;
                break;
            }
        }

        if ($recommendedPlan === null) {
            return new JsonResponse(['error' => 'The recommended plan could not be found.'], Response::HTTP_NOT_FOUND);
        }

        $exerciseIds = $recommendation['exerciseIds'];
        $recommendedExercises = [];
        foreach ($recommendedPlan->getExercises() as $exercise) {
            if ($exercise->getExerciseId() !== null && in_array($exercise->getExerciseId(), $exerciseIds, true)) {
                $recommendedExercises[] = [
                    'id' => $exercise->getExerciseId(),
                    'title' => $exercise->getTitle(),
                    'duration' => $exercise->getDuration(),
                    'difficulty' => $exercise->getDifficultyLevel(),
                    'description' => $exercise->getDescription(),
                    'url' => $this->generateUrl('front_exercise_show', ['exerciseId' => $exercise->getExerciseId()]),
                ];
            }
        }

        $planId = $recommendedPlan->getPlanId();
        $progress = $planId !== null
            ? ($planProgressMap[$planId] ?? ['completed' => 0, 'total' => $recommendedPlan->getExercises()->count(), 'percentage' => 0])
            : ['completed' => 0, 'total' => $recommendedPlan->getExercises()->count(), 'percentage' => 0];
        $favoriteCount = $planId !== null
            ? ($favoritePlanRepository->findFavoriteCountsForPlanIds([$planId])[$planId] ?? 0)
            : 0;

        return new JsonResponse([
            'detectedMood' => $detectedMood,
            'summary' => $recommendation['summary'],
            'encouragement' => $recommendation['encouragement'],
            'source' => $recommendation['source'],
            'plan' => [
                'id' => $planId,
                'title' => $recommendedPlan->getTitle(),
                'description' => $recommendedPlan->getDescription(),
                'goals' => $recommendedPlan->getGoals(),
                'image' => $planId !== null && isset($planImages[$planId]) ? $this->generateUrl('app_entry') : null,
                'imagePath' => $planId !== null && isset($planImages[$planId]) ? '/uploads/plans/' . $planImages[$planId] : null,
                'coach' => $ownerNames[$recommendedPlan->getUserId()] ?? 'Unknown coach',
                'favorites' => $favoriteCount,
                'exerciseCount' => $recommendedPlan->getExercises()->count(),
                'progress' => $progress,
                'url' => $this->generateUrl('front_coaching_plan_show', ['planId' => $recommendedPlan->getPlanId()]),
            ],
            'exercises' => $recommendedExercises,
        ]);
    }

    #[Route('/{planId}/favorite-toggle', name: 'front_coaching_plan_favorite_toggle', methods: ['POST'])]
    public function toggleFavorite(
        int $planId,
        CoachingPlanRepository $repository,
        FavoritePlanRepository $favoritePlanRepository,
        UserRepository $users,
        Request $request,
        EntityManagerInterface $entityManager,
        NotifierInterface $notifier,
        LoggerInterface $logger
    ): Response {
        if ($guard = $this->requireFrontUser($request)) {
            return $guard;
        }

        if ((string) $request->getSession()->get('user_role', '') !== 'PATIENT') {
            $this->addFlash('error', 'Only patients can save favorite coaching plans.');

            return $this->redirectToRoute('front_coaching_plan_index');
        }

        $plan = $repository->find($planId);
        if (!$plan) {
            throw $this->createNotFoundException('Coaching plan not found.');
        }

        if (!$this->isCsrfTokenValid('front_toggle_favorite_plan_' . $planId, (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Invalid favorite request.');

            return $this->redirect((string) $request->request->get('redirect', $this->generateUrl('front_coaching_plan_index')));
        }

        $user = $users->find((int) $request->getSession()->get('user_id'));
        if ($user === null) {
            return $this->redirectToRoute('login');
        }

        $existing = $favoritePlanRepository->findOneForUserAndPlan((int) $user->getId(), $planId);
        $favoriteWasAdded = false;

        if ($existing !== null) {
            $entityManager->remove($existing);
            $this->addFlash('success', 'Plan removed from favorites.');
        } else {
            $favorite = new FavoritePlan();
            $favorite->setUser($user);
            $favorite->setPlan($plan);
            $favorite->setCreatedAt(new \DateTimeImmutable());
            $entityManager->persist($favorite);
            $favoriteWasAdded = true;
            $this->addFlash('success', 'Plan added to favorites.');
        }

        $entityManager->flush();

        if ($favoriteWasAdded) {
            $coach = $users->find($plan->getUserId());

            if (
                $coach !== null
                && $coach->getId() !== $user->getId()
                && trim($coach->getEmail()) !== ''
            ) {
                try {
                    $notification = (new Notification('Your coaching plan was added to favorites.', ['email']))
                        ->content(sprintf(
                            '%s added your coaching plan "%s" to favorites.',
                            $user->getName(),
                            $plan->getTitle()
                        ))
                        ->importance(Notification::IMPORTANCE_MEDIUM);

                    $notifier->send($notification, new Recipient($coach->getEmail()));
                } catch (\Throwable $exception) {
                    $logger->warning('Coach favorite notification could not be sent.', [
                        'plan_id' => $planId,
                        'coach_id' => $coach->getId(),
                        'patient_id' => $user->getId(),
                        'error' => $exception->getMessage(),
                    ]);
                }

                $coachNotification = new CoachNotification();
                $coachNotification->setCoach($coach);
                $coachNotification->setPatient($user);
                $coachNotification->setPlan($plan);
                $coachNotification->setMessage(sprintf(
                    '%s liked your plan "%s".',
                    $user->getName(),
                    $plan->getTitle()
                ));
                $coachNotification->setIsRead(false);
                $coachNotification->setCreatedAt(new \DateTimeImmutable());
                $entityManager->persist($coachNotification);
                $entityManager->flush();
            }
        }

        return $this->redirect((string) $request->request->get('redirect', $this->generateUrl('front_coaching_plan_index')));
    }

    #[Route('/{planId}/edit', name: 'front_coaching_plan_edit', methods: ['GET', 'POST'])]
    public function edit(
        int $planId,
        CoachingPlanRepository $repository,
        CoachingMediaHelper $mediaHelper,
        Request $request,
        EntityManagerInterface $entityManager
    ): Response {
        if ($guard = $this->requireCoach($request)) {
            return $guard;
        }

        $plan = $repository->find($planId);
        if (!$plan) {
            throw $this->createNotFoundException('Coaching plan not found.');
        }

        if ($guard = $this->requireOwnedPlan($request, $plan)) {
            return $guard;
        }

        $oldImage = $plan->getImagePath();
        $form = $this->createForm(CoachingPlanType::class, $plan, [
            'user_locked' => true,
            'ui_lang' => $request->getSession()->get('coaching_lang', 'en'),
        ]);
        $form->handleRequest($request);

        $plan->setUserId((int) $request->getSession()->get('user_id'));

        if ($form->isSubmitted() && $form->isValid()) {
            $imageFile = $form->get('imageFile')->getData();
            if ($imageFile) {
                $this->handleImageUpload($imageFile, $plan);
            } else {
                $plan->setImagePath($oldImage);
            }

            $entityManager->flush();
            $this->addFlash('success', 'Coaching plan updated successfully.');

            return $this->redirectToRoute('front_coaching_plan_show', ['planId' => $plan->getPlanId()]);
        }

        return $this->render('front_office/coaching_plan/edit.html.twig', [
            'plan' => $plan,
            'planImage' => $mediaHelper->resolvePlanFilename($plan->getImagePath()),
            'form' => $form->createView(),
        ]);
    }

    #[Route('/{planId}/delete', name: 'front_coaching_plan_delete', methods: ['POST'])]
    public function delete(
        int $planId,
        CoachingPlanRepository $repository,
        Request $request,
        EntityManagerInterface $entityManager
    ): Response {
        if ($guard = $this->requireCoach($request)) {
            return $guard;
        }

        $plan = $repository->find($planId);
        if (!$plan) {
            throw $this->createNotFoundException('Coaching plan not found.');
        }

        if ($guard = $this->requireOwnedPlan($request, $plan)) {
            return $guard;
        }

        if ($this->isCsrfTokenValid('front_delete_plan_' . $plan->getPlanId(), (string) $request->request->get('_token'))) {
            foreach ($plan->getExercises() as $exercise) {
                $entityManager->remove($exercise);
            }

            $entityManager->remove($plan);
            $entityManager->flush();
            $this->addFlash('success', 'Coaching plan deleted successfully.');
        } else {
            $this->addFlash('error', 'Invalid delete request.');
        }

        return $this->redirectToRoute('front_coaching_plan_index');
    }

    /**
     * @param iterable<CoachingPlan> $plans
     * @return array<int, string>
     */
    private function buildPlanImageMap(iterable $plans, CoachingMediaHelper $mediaHelper): array
    {
        $images = [];

        foreach ($plans as $plan) {
            $filename = $mediaHelper->resolvePlanFilename($plan->getImagePath());
            if ($filename !== null && $plan->getPlanId() !== null) {
                $images[$plan->getPlanId()] = $filename;
            }
        }

        return $images;
    }

    /**
     * @param iterable<CoachingPlan> $plans
     * @return array<int, string>
     */
    /**
     * @param iterable<int, CoachingPlan> $plans
     * @return array<int, string>
     */
    private function buildOwnerMap(iterable $plans, UserRepository $users): array
    {
        $ownerIds = [];
        foreach ($plans as $plan) {
            $ownerIds[] = $plan->getUserId();
        }

        $ownerIds = array_values(array_unique(array_filter($ownerIds, static fn (?int $id): bool => $id !== null)));
        if ($ownerIds === []) {
            return [];
        }

        $ownerMap = [];
        foreach ($users->findBy(['id' => $ownerIds]) as $user) {
            $userId = $user->getId();
            if ($userId === null) {
                continue;
            }

            $ownerMap[$userId] = $user->getName();
        }

        return $ownerMap;
    }

    /**
     * @param Exercise[] $exercises
     * @return array<int, string>
     */
    private function buildExerciseImageMap(array $exercises, CoachingMediaHelper $mediaHelper): array
    {
        $images = [];

        foreach ($exercises as $exercise) {
            $filename = $mediaHelper->resolveExerciseFilename($exercise->getImage());
            if ($filename !== null && $exercise->getExerciseId() !== null) {
                $images[$exercise->getExerciseId()] = $filename;
            }
        }

        return $images;
    }

    private function handleImageUpload(mixed $imageFile, CoachingPlan $plan): void
    {
        if (!$imageFile) {
            return;
        }

        $newFilename = uniqid('', true) . '.' . $imageFile->guessExtension();

        try {
            $imageFile->move($this->getParameter('plan_images_directory'), $newFilename);
            $plan->setImagePath($newFilename);
        } catch (FileException) {
            $this->addFlash('error', 'The plan image could not be uploaded.');
        }
    }

    private function requireFrontUser(Request $request): ?Response
    {
        $userId = $request->getSession()->get('user_id');
        $role = (string) $request->getSession()->get('user_role', '');

        if (!$userId) {
            return $this->redirectToRoute('login');
        }

        if ($role === 'ADMIN') {
            return $this->redirectToRoute('back_coaching_plan_index');
        }

        return null;
    }

    private function requireCoach(Request $request): ?Response
    {
        if ($guard = $this->requireFrontUser($request)) {
            return $guard;
        }

        if ((string) $request->getSession()->get('user_role', '') !== 'COACH') {
            $this->addFlash('error', 'Only coaches can access the coaching workspace.');

            return $this->redirectToRoute('front_content_index');
        }

        return null;
    }

    private function requireCoachingViewer(Request $request): ?Response
    {
        if ($guard = $this->requireFrontUser($request)) {
            return $guard;
        }

        $role = (string) $request->getSession()->get('user_role', '');
        if (!in_array($role, ['COACH', 'PATIENT', 'THERAPIST'], true)) {
            $this->addFlash('error', 'This coaching area is available to coaches, patients, and therapists.');

            return $this->redirectToRoute('front_content_index');
        }

        return null;
    }

    private function requireOwnedPlan(Request $request, CoachingPlan $plan): ?Response
    {
        $coachId = (int) $request->getSession()->get('user_id');

        if ($plan->getUserId() !== $coachId) {
            $this->addFlash('error', 'You can only manage plans assigned to your coach profile.');

            return $this->redirectToRoute('front_coaching_plan_index');
        }

        return null;
    }

    private function canManagePlan(Request $request, CoachingPlan $plan): bool
    {
        return (string) $request->getSession()->get('user_role', '') === 'COACH'
            && (int) $request->getSession()->get('user_id') === $plan->getUserId();
    }

    /**
     * @return array{text:string,author:string}
     */
    private function resolveStableQuote(Request $request, CoachingQuoteService $quoteService): array
    {
        $session = $request->getSession();
        $stored = $session->get('coaching_daily_quote');

        if ($session->get('coaching_preserve_dynamic_copy_once') && is_array($stored) && isset($stored['text'], $stored['author'])) {
            return [
                'text' => (string) $stored['text'],
                'author' => (string) $stored['author'],
            ];
        }

        $quote = $quoteService->getDailyQuote();
        $session->set('coaching_daily_quote', $quote);

        return $quote;
    }

    private function resolveStableAdvice(Request $request, CoachingAdviceService $adviceService): string
    {
        $session = $request->getSession();
        $stored = $session->get('coaching_daily_advice');

        if ($session->get('coaching_preserve_dynamic_copy_once') && is_string($stored) && trim($stored) !== '') {
            return $stored;
        }

        $advice = $adviceService->getPlanAdvice(new CoachingPlan(), []);
        $session->set('coaching_daily_advice', $advice);

        return $advice;
    }

    private function mapMoodToFeeling(string $mood): string
    {
        $mood = mb_strtolower(trim($mood));

        return match ($mood) {
            'sad' => 'I look sad and emotionally low. I need something grounding and gentle.',
            'angry' => 'I look tense and frustrated. I need something calming and steadying.',
            'fearful' => 'I look fearful and anxious. I need something soothing and stabilizing.',
            'disgusted' => 'I look overwhelmed and uncomfortable. I need something gentle and grounding.',
            'surprised' => 'I look startled and overstimulated. I need something that slows me down and helps me reset.',
            'neutral' => 'I look mentally flat or tired. I need a gentle plan to reset focus and energy.',
            'happy' => 'I look calm and open. I want a supportive plan to keep my momentum going.',
            default => 'I look stressed and I need something calming, grounding, and easy to start.',
        };
    }

    /**
     * @param CoachingPlan[] $plans
     * @param array<int, array{
     *     completed:int,
     *     total:int,
     *     percentage:int,
     *     statuses:array<int,string>,
     *     not_started:int,
     *     in_progress:int,
     *     skipped:int
     * }> $planProgressMap
     * @param array<int, string> $ownerNames
     * @return array{
     *     plan:CoachingPlan,
     *     exerciseId:int,
     *     completed:int,
     *     total:int,
     *     percentage:int,
     *     pending:int,
     *     message:string
     * }|null
     */
    private function buildPatientReminder(
        Request $request,
        array $plans,
        array $planProgressMap,
        CoachingMediaHelper $mediaHelper,
        array $ownerNames
    ): ?array {
        if ((string) $request->getSession()->get('user_role', '') !== 'PATIENT') {
            return null;
        }

        if ((bool) $request->getSession()->get('patient_coaching_reminder_dismissed', false)) {
            return null;
        }

        $bestPlan = null;
        $bestScore = null;
        $bestProgress = null;

        foreach ($plans as $plan) {
            $planId = $plan->getPlanId();
            if ($planId === null) {
                continue;
            }

            $progress = $planProgressMap[$planId] ?? null;
            if ($progress === null) {
                continue;
            }

            $total = (int) $progress['total'];
            $completed = (int) $progress['completed'];
            $inProgress = (int) $progress['in_progress'];
            $pending = max(0, $total - $completed);
            $started = $completed + $inProgress + (int) $progress['skipped'];

            if ($total === 0 || $pending === 0) {
                continue;
            }

            if ($started === 0) {
                continue;
            }

            $score = [
                $inProgress > 0 ? 1 : 0,
                (int) $progress['percentage'],
                $pending,
                $planId,
            ];

            if ($bestScore === null || $score > $bestScore) {
                $bestScore = $score;
                $bestPlan = $plan;
                $bestProgress = $progress;
            }
        }

        if ($bestPlan === null || $bestProgress === null || $bestPlan->getPlanId() === null) {
            return null;
        }

        $nextExerciseId = null;
        foreach ($bestPlan->getExercises() as $exercise) {
            $exerciseId = $exercise->getExerciseId();
            if ($exerciseId === null) {
                continue;
            }

            $status = $bestProgress['statuses'][$exerciseId] ?? null;
            if ($status !== \App\Entity\ExerciseProgress::STATUS_COMPLETED) {
                $nextExerciseId = $exerciseId;
                break;
            }
        }

        if ($nextExerciseId === null) {
            return null;
        }

        $pending = max(0, (int) $bestProgress['total'] - (int) $bestProgress['completed']);
        $message = $bestProgress['percentage'] > 0
            ? sprintf(
                "You're already %d%% through this plan. %d exercise%s left to complete.",
                (int) $bestProgress['percentage'],
                $pending,
                $pending === 1 ? '' : 's'
            )
            : sprintf(
                "A small step is enough to restart momentum. %d exercise%s are waiting for you here.",
                $pending,
                $pending === 1 ? '' : 's'
            );

        return [
            'plan' => $bestPlan,
            'exerciseId' => $nextExerciseId,
            'completed' => (int) $bestProgress['completed'],
            'total' => (int) $bestProgress['total'],
            'percentage' => (int) $bestProgress['percentage'],
            'pending' => $pending,
            'message' => $message,
        ];
    }
}
