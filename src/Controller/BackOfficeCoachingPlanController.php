<?php

namespace App\Controller;

use App\Entity\CoachingAiPlanGenerator;
use App\Entity\CoachingPlan;
use App\Form\CoachingPlanType;
use App\Form\AiCoachingPlanType;
use App\Exception\AiPlanGenerationException;
use App\Repository\CoachingPlanRepository;
use App\Service\CoachingMediaHelper;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\File\Exception\FileException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/backoffice/coaching-plans')]
class BackOfficeCoachingPlanController extends AbstractController
{
    #[Route('', name: 'back_coaching_plan_index', methods: ['GET'])]
    public function index(CoachingPlanRepository $repository, CoachingMediaHelper $mediaHelper, Request $request): Response
    {
        if ($guard = $this->requireAdmin($request)) {
            return $guard;
        }

        $query = mb_strtolower(trim((string) $request->query->get('q', '')));
        $allPlans = $repository->findBy([], ['planId' => 'DESC']);
        $plans = array_values(array_filter($allPlans, static function (CoachingPlan $plan) use ($query): bool {
            if ($query === '') {
                return true;
            }

            return str_contains(mb_strtolower((string) $plan->getTitle()), $query)
                || str_contains(mb_strtolower((string) $plan->getDescription()), $query)
                || str_contains(mb_strtolower((string) $plan->getGoals()), $query)
                || str_contains((string) $plan->getUserId(), $query);
        }));

        $selectedPlan = $plans[0] ?? null;
        $selectedExercise = null;
        $previewId = (int) $request->query->get('preview', 0);
        $previewExerciseId = (int) $request->query->get('preview_exercise', 0);
        if ($previewId > 0) {
            foreach ($plans as $plan) {
                if ($plan->getPlanId() === $previewId) {
                    $selectedPlan = $plan;
                    break;
                }
            }
        }

        if ($previewExerciseId > 0) {
            foreach ($plans as $plan) {
                foreach ($plan->getExercises() as $exercise) {
                    if ($exercise->getExerciseId() === $previewExerciseId) {
                        $selectedPlan = $plan;
                        $selectedExercise = $exercise;
                        break 2;
                    }
                }
            }
        }

        $planImages = $this->buildPlanImageMap($allPlans, $mediaHelper);
        $exerciseImages = [];
        if ($selectedPlan !== null) {
            foreach ($selectedPlan->getExercises() as $exercise) {
                $filename = $mediaHelper->resolveExerciseFilename($exercise->getImage());
                if ($filename !== null && $exercise->getExerciseId() !== null) {
                    $exerciseImages[$exercise->getExerciseId()] = $filename;
                }
            }
        }

        return $this->render('back_office/coaching_plan/index.html.twig', [
            'plans' => $plans,
            'selectedPlan' => $selectedPlan,
            'selectedExercise' => $selectedExercise,
            'planImages' => $planImages,
            'exerciseImages' => $exerciseImages,
            'filters' => [
                'q' => $request->query->get('q', ''),
            ],
            'stats' => [
                'total' => count($allPlans),
                'visible' => count($plans),
                'exercises' => array_sum(array_map(static fn (CoachingPlan $plan): int => $plan->getExercises()->count(), $allPlans)),
                'withImages' => count(array_filter($allPlans, static fn (CoachingPlan $plan): bool => $plan->getImageFilename() !== null)),
            ],
        ]);
    }

    #[Route('/new', name: 'back_coaching_plan_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $entityManager): Response
    {
        if ($guard = $this->requireAdmin($request)) {
            return $guard;
        }

        $plan = new CoachingPlan();
        $plan->setUserId((int) $request->getSession()->get('user_id'));
        $form = $this->createForm(CoachingPlanType::class, $plan, [
            'user_locked' => true,
        ]);
        $form->handleRequest($request);

        $plan->setUserId((int) $request->getSession()->get('user_id'));

        if ($form->isSubmitted() && $form->isValid()) {
            $this->handleImageUpload($form->get('imageFile')->getData(), $plan);
            $entityManager->persist($plan);
            $entityManager->flush();
            $this->addFlash('success', 'Coaching plan created successfully.');

            return $this->redirectToRoute('back_coaching_plan_index', ['preview' => $plan->getPlanId()]);
        }

        return $this->render('back_office/coaching_plan/new.html.twig', [
            'plan' => $plan,
            'form' => $form->createView(),
        ]);
    }

    #[Route('/generate-ai', name: 'back_coaching_plan_generate_ai', methods: ['GET', 'POST'])]
    public function generateAi(
        Request $request,
        EntityManagerInterface $entityManager,
        CoachingAiPlanGenerator $aiPlanGenerator
    ): Response {
        if ($guard = $this->requireAdmin($request)) {
            return $guard;
        }

        $form = $this->createForm(AiCoachingPlanType::class, [
            'exerciseCount' => 5,
            'preferredDifficulty' => 'Medium',
        ], [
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

                return $this->redirectToRoute('back_coaching_plan_index', ['preview' => $plan->getPlanId()]);
            } catch (AiPlanGenerationException $exception) {
                $form->addError(new FormError($exception->getMessage()));
            }
        }

        return $this->render('back_office/coaching_plan/generate_ai.html.twig', [
            'form' => $form->createView(),
        ]);
    }

    #[Route('/{planId}/edit', name: 'back_coaching_plan_edit', methods: ['GET', 'POST'])]
    public function edit(
        int $planId,
        CoachingPlanRepository $repository,
        CoachingMediaHelper $mediaHelper,
        Request $request,
        EntityManagerInterface $entityManager
    ): Response {
        if ($guard = $this->requireAdmin($request)) {
            return $guard;
        }

        $plan = $repository->find($planId);
        if (!$plan) {
            throw $this->createNotFoundException('Coaching plan not found.');
        }

        $oldImage = $plan->getImagePath();
        $form = $this->createForm(CoachingPlanType::class, $plan, [
            'user_locked' => true,
        ]);
        $form->handleRequest($request);

        if ($plan->getUserId() === null) {
            $plan->setUserId((int) $request->getSession()->get('user_id'));
        }

        if ($form->isSubmitted() && $form->isValid()) {
            $imageFile = $form->get('imageFile')->getData();
            if ($imageFile) {
                $this->handleImageUpload($imageFile, $plan);
            } else {
                $plan->setImagePath($oldImage);
            }

            $entityManager->flush();
            $this->addFlash('success', 'Coaching plan updated successfully.');

            return $this->redirectToRoute('back_coaching_plan_index', ['preview' => $plan->getPlanId()]);
        }

        return $this->render('back_office/coaching_plan/edit.html.twig', [
            'plan' => $plan,
            'planImage' => $mediaHelper->resolvePlanFilename($plan->getImagePath()),
            'form' => $form->createView(),
        ]);
    }

    #[Route('/{planId}/delete', name: 'back_coaching_plan_delete', methods: ['POST'])]
    public function delete(
        int $planId,
        CoachingPlanRepository $repository,
        Request $request,
        EntityManagerInterface $entityManager
    ): Response {
        if ($guard = $this->requireAdmin($request)) {
            return $guard;
        }

        $plan = $repository->find($planId);
        if (!$plan) {
            throw $this->createNotFoundException('Coaching plan not found.');
        }

        if ($this->isCsrfTokenValid('delete_plan_' . $plan->getPlanId(), (string) $request->request->get('_token'))) {
            foreach ($plan->getExercises() as $exercise) {
                $entityManager->remove($exercise);
            }

            $entityManager->remove($plan);
            $entityManager->flush();
            $this->addFlash('success', 'Coaching plan deleted successfully.');
        } else {
            $this->addFlash('error', 'Invalid delete request.');
        }

        return $this->redirectToRoute('back_coaching_plan_index');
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

    private function requireAdmin(Request $request): ?Response
    {
        $userId = $request->getSession()->get('user_id');
        $role = (string) $request->getSession()->get('user_role', '');

        if (!$userId) {
            return $this->redirectToRoute('login');
        }

        return match ($role) {
            'ADMIN' => null,
            'COACH' => $this->redirectToRoute('front_coaching_plan_index'),
            default => $this->redirectToRoute('front_content_index'),
        };
    }
}
