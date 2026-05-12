<?php

namespace App\Controller;

use App\Entity\CoachingPlan;
use App\Entity\Exercise;
use App\Entity\ExerciseProgress;
use App\Form\ExerciseType;
use App\Repository\CoachingPlanRepository;
use App\Repository\ExerciseRepository;
use App\Repository\UserRepository;
use App\Service\CoachingGamificationService;
use App\Service\CoachingMediaHelper;
use App\Service\ExerciseProgressService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\Exception\FileException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/frontoffice/exercises')]
class ExerciseController extends AbstractController
{
    #[Route('', name: 'front_exercise_index', methods: ['GET'])]
    public function index(Request $request): Response
    {
        if ($guard = $this->requireCoachingViewer($request)) {
            return $guard;
        }

        return $this->redirectToRoute('front_coaching_plan_index');
    }

    #[Route('/plan/{planId}/new', name: 'front_exercise_new', methods: ['GET', 'POST'])]
    public function newForPlan(
        int $planId,
        CoachingPlanRepository $planRepository,
        Request $request,
        EntityManagerInterface $entityManager
    ): Response {
        if ($guard = $this->requireCoach($request)) {
            return $guard;
        }

        $plan = $planRepository->find($planId);
        if (!$plan) {
            throw $this->createNotFoundException('Coaching plan not found.');
        }

        if ($guard = $this->requireOwnedPlan($request, $plan)) {
            return $guard;
        }

        $exercise = new Exercise();
        $exercise->setCoachingPlan($plan);

        $form = $this->createForm(ExerciseType::class, $exercise, [
            'plan_locked' => true,
            'therapist_id' => (int) $request->getSession()->get('user_id'),
            'ui_lang' => $request->getSession()->get('coaching_lang', 'en'),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->handleImageUpload($form->get('imageFile')->getData(), $exercise);
            $entityManager->persist($exercise);
            $entityManager->flush();

            $this->addFlash('success', 'Exercise created successfully.');

            return $this->redirectToRoute('front_coaching_plan_show', ['planId' => $plan->getPlanId()]);
        }

        return $this->render('front_office/exercise/new.html.twig', [
            'form' => $form->createView(),
            'plan' => $plan,
        ]);
    }

    #[Route('/{exerciseId}', name: 'front_exercise_show', methods: ['GET'])]
    public function show(
        int $exerciseId,
        ExerciseRepository $repository,
        CoachingMediaHelper $mediaHelper,
        ExerciseProgressService $progressService,
        Request $request
    ): Response
    {
        if ($guard = $this->requireCoachingViewer($request)) {
            return $guard;
        }

        $exercise = $repository->find($exerciseId);
        if (!$exercise) {
            throw $this->createNotFoundException('Exercise not found.');
        }

        return $this->render('front_office/exercise/show.html.twig', [
            'exercise' => $exercise,
            'exerciseImage' => $mediaHelper->resolveExerciseFilename($exercise->getImage()),
            'progressStatus' => $progressService->getStatusForExercise((int) $request->getSession()->get('user_id'), $exercise),
            'progressStatuses' => ExerciseProgress::STATUSES,
            'canManageExercise' => $this->canManagePlan($request, $exercise->getCoachingPlan()),
        ]);
    }

    #[Route('/{exerciseId}/progress', name: 'front_exercise_progress', methods: ['POST'])]
    public function updateProgress(
        int $exerciseId,
        ExerciseRepository $repository,
        UserRepository $users,
        CoachingGamificationService $gamificationService,
        ExerciseProgressService $progressService,
        Request $request
    ): Response {
        if ($guard = $this->requireCoachingViewer($request)) {
            return $guard;
        }

        $exercise = $repository->find($exerciseId);
        if (!$exercise) {
            throw $this->createNotFoundException('Exercise not found.');
        }

        if (!$this->isCsrfTokenValid('front_progress_exercise_' . $exerciseId, (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Invalid progress update request.');

            return $this->redirectToRoute('front_exercise_show', ['exerciseId' => $exerciseId]);
        }

        $status = (string) $request->request->get('status', ExerciseProgress::STATUS_NOT_STARTED);
        if (!in_array($status, ExerciseProgress::STATUSES, true)) {
            $this->addFlash('error', 'Please choose a valid progress status.');

            return $this->redirectToRoute('front_exercise_show', ['exerciseId' => $exerciseId]);
        }

        $user = $users->find((int) $request->getSession()->get('user_id'));
        if ($user === null) {
            return $this->redirectToRoute('login');
        }

        $previousStatus = $progressService->getStatusForExercise((int) $user->getId(), $exercise);
        $progressService->upsertStatus($user, $exercise, $status);
        $reward = $gamificationService->awardExerciseCompletion($user, $exercise, $previousStatus, $status);

        if ($reward['xpEarned'] > 0) {
            if ($reward['newBadges'] !== []) {
                $request->getSession()->set('pending_coaching_badge_celebration', [
                    'xpEarned' => $reward['xpEarned'],
                    'totalXp' => $reward['totalXp'],
                    'level' => $reward['level'],
                    'newBadges' => $reward['newBadges'],
                    'exerciseTitle' => $exercise->getTitle(),
                ]);
            } else {
                $this->addFlash(
                    'success',
                    sprintf(
                        'Exercise completed. +%d XP earned. You now have %d XP and reached Level %d.',
                        $reward['xpEarned'],
                        $reward['totalXp'],
                        $reward['level']
                    )
                );
            }
        } else {
            $this->addFlash('success', 'Your progress was updated.');
        }

        return $this->redirectToRoute('front_exercise_show', ['exerciseId' => $exerciseId]);
    }

    #[Route('/{exerciseId}/edit', name: 'front_exercise_edit', methods: ['GET', 'POST'])]
    public function edit(
        int $exerciseId,
        ExerciseRepository $repository,
        CoachingMediaHelper $mediaHelper,
        Request $request,
        EntityManagerInterface $entityManager
    ): Response {
        if ($guard = $this->requireCoach($request)) {
            return $guard;
        }

        $exercise = $repository->find($exerciseId);
        if (!$exercise) {
            throw $this->createNotFoundException('Exercise not found.');
        }

        if ($guard = $this->requireOwnedPlan($request, $exercise->getCoachingPlan())) {
            return $guard;
        }

        $oldImage = $exercise->getImage();
        $form = $this->createForm(ExerciseType::class, $exercise, [
            'therapist_id' => (int) $request->getSession()->get('user_id'),
            'ui_lang' => $request->getSession()->get('coaching_lang', 'en'),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $imageFile = $form->get('imageFile')->getData();
            if ($imageFile) {
                $this->handleImageUpload($imageFile, $exercise);
            } else {
                $exercise->setImage($oldImage);
            }

            $entityManager->flush();
            $this->addFlash('success', 'Exercise updated successfully.');

            return $this->redirectToRoute('front_exercise_show', ['exerciseId' => $exercise->getExerciseId()]);
        }

        return $this->render('front_office/exercise/edit.html.twig', [
            'exercise' => $exercise,
            'exerciseImage' => $mediaHelper->resolveExerciseFilename($exercise->getImage()),
            'form' => $form->createView(),
        ]);
    }

    #[Route('/{exerciseId}/delete', name: 'front_exercise_delete', methods: ['POST'])]
    public function delete(int $exerciseId, ExerciseRepository $repository, Request $request, EntityManagerInterface $entityManager): Response
    {
        if ($guard = $this->requireCoach($request)) {
            return $guard;
        }

        $exercise = $repository->find($exerciseId);
        if (!$exercise) {
            throw $this->createNotFoundException('Exercise not found.');
        }

        if ($guard = $this->requireOwnedPlan($request, $exercise->getCoachingPlan())) {
            return $guard;
        }

        $planId = $exercise->getCoachingPlan()?->getPlanId();

        if ($this->isCsrfTokenValid('front_delete_exercise_' . $exercise->getExerciseId(), (string) $request->request->get('_token'))) {
            $entityManager->remove($exercise);
            $entityManager->flush();
            $this->addFlash('success', 'Exercise deleted successfully.');
        } else {
            $this->addFlash('error', 'Invalid delete request.');
        }

        if ($planId !== null) {
            return $this->redirectToRoute('front_coaching_plan_show', ['planId' => $planId]);
        }

        return $this->redirectToRoute('front_coaching_plan_index');
    }

    private function handleImageUpload(mixed $imageFile, Exercise $exercise): void
    {
        if (!$imageFile) {
            return;
        }

        $newFilename = uniqid('', true) . '.' . $imageFile->guessExtension();

        try {
            $imageFile->move($this->getParameter('exercise_images_directory'), $newFilename);
            $exercise->setImage($newFilename);
        } catch (FileException) {
            $this->addFlash('error', 'The exercise image could not be uploaded.');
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
            $this->addFlash('error', 'Only coaches can access the exercise workspace.');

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

    private function requireOwnedPlan(Request $request, ?CoachingPlan $plan): ?Response
    {
        $coachId = (int) $request->getSession()->get('user_id');

        if (!$plan || $plan->getUserId() !== $coachId) {
            $this->addFlash('error', 'You can only manage exercises inside your own coaching plans.');

            if ($plan?->getPlanId() !== null) {
                return $this->redirectToRoute('front_coaching_plan_show', ['planId' => $plan->getPlanId()]);
            }

            return $this->redirectToRoute('front_coaching_plan_index');
        }

        return null;
    }

    private function canManagePlan(Request $request, ?CoachingPlan $plan): bool
    {
        return $plan !== null
            && (string) $request->getSession()->get('user_role', '') === 'COACH'
            && (int) $request->getSession()->get('user_id') === $plan->getUserId();
    }
}
