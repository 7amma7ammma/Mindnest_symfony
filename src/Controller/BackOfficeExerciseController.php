<?php

namespace App\Controller;

use App\Entity\Exercise;
use App\Form\ExerciseType;
use App\Repository\CoachingPlanRepository;
use App\Repository\ExerciseRepository;
use App\Service\CoachingMediaHelper;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\Exception\FileException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/backoffice/exercises')]
class BackOfficeExerciseController extends AbstractController
{
    #[Route('', name: 'back_exercise_index', methods: ['GET'])]
    public function index(Request $request): Response
    {
        if ($guard = $this->requireAdmin($request)) {
            return $guard;
        }

        return $this->redirectToRoute('back_coaching_plan_index');
    }

    #[Route('/new', name: 'back_exercise_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $entityManager, CoachingPlanRepository $plans): Response
    {
        if ($guard = $this->requireAdmin($request)) {
            return $guard;
        }

        $exercise = new Exercise();
        $planId = (int) $request->query->get('plan', 0);
        if ($planId > 0) {
            $plan = $plans->find($planId);
            if ($plan !== null) {
                $exercise->setCoachingPlan($plan);
            }
        }

        $form = $this->createForm(ExerciseType::class, $exercise);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->handleImageUpload($form->get('imageFile')->getData(), $exercise);
            $entityManager->persist($exercise);
            $entityManager->flush();
            $this->addFlash('success', 'Exercise created successfully.');

            return $this->redirectToRoute('back_coaching_plan_index', ['preview' => $exercise->getCoachingPlan()?->getPlanId()]);
        }

        return $this->render('back_office/exercise/new.html.twig', [
            'exercise' => $exercise,
            'form' => $form->createView(),
        ]);
    }

    #[Route('/{exerciseId}/edit', name: 'back_exercise_edit', methods: ['GET', 'POST'])]
    public function edit(
        int $exerciseId,
        ExerciseRepository $repository,
        CoachingMediaHelper $mediaHelper,
        Request $request,
        EntityManagerInterface $entityManager
    ): Response {
        if ($guard = $this->requireAdmin($request)) {
            return $guard;
        }

        $exercise = $repository->find($exerciseId);
        if (!$exercise) {
            throw $this->createNotFoundException('Exercise not found.');
        }

        $oldImage = $exercise->getImage();
        $form = $this->createForm(ExerciseType::class, $exercise);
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

            return $this->redirectToRoute('back_coaching_plan_index', ['preview' => $exercise->getCoachingPlan()?->getPlanId()]);
        }

        return $this->render('back_office/exercise/edit.html.twig', [
            'exercise' => $exercise,
            'exerciseImage' => $mediaHelper->resolveExerciseFilename($exercise->getImage()),
            'form' => $form->createView(),
        ]);
    }

    #[Route('/{exerciseId}/delete', name: 'back_exercise_delete', methods: ['POST'])]
    public function delete(int $exerciseId, ExerciseRepository $repository, Request $request, EntityManagerInterface $entityManager): Response
    {
        if ($guard = $this->requireAdmin($request)) {
            return $guard;
        }

        $exercise = $repository->find($exerciseId);
        if (!$exercise) {
            throw $this->createNotFoundException('Exercise not found.');
        }

        $planId = $exercise->getCoachingPlan()?->getPlanId();

        if ($this->isCsrfTokenValid('delete_exercise_' . $exercise->getExerciseId(), (string) $request->request->get('_token'))) {
            $entityManager->remove($exercise);
            $entityManager->flush();
            $this->addFlash('success', 'Exercise deleted successfully.');
        } else {
            $this->addFlash('error', 'Invalid delete request.');
        }

        return $this->redirectToRoute('back_coaching_plan_index', ['preview' => $planId]);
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
