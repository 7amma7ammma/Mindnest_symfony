<?php

namespace App\Controller;

use App\Entity\Comment;
use App\Entity\Content;
use App\Entity\SessionFeedback;
use App\Entity\TherapySession;
use App\Entity\User;
use App\Repository\CoachingPlanRepository;
use App\Repository\ExerciseRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class AdminDashboardController extends AbstractController
{
    #[Route('/backoffice', name: 'back_dashboard_home', methods: ['GET'])]
    #[Route('/backoffice/dashboard', name: 'back_dashboard_index', methods: ['GET'])]
    public function index(
        Request $request,
        EntityManagerInterface $entityManager,
        CoachingPlanRepository $coachingPlanRepository,
        ExerciseRepository $exerciseRepository
    ): Response {
        $role = (string) $request->getSession()->get('user_role', '');
        if ($role !== 'ADMIN') {
            return $this->redirectToRoute('front_about');
        }

        $userRepository = $entityManager->getRepository(User::class);
        $contentRepository = $entityManager->getRepository(Content::class);
        $commentRepository = $entityManager->getRepository(Comment::class);
        $sessionRepository = $entityManager->getRepository(TherapySession::class);
        $feedbackRepository = $entityManager->getRepository(SessionFeedback::class);

        return $this->render('back_office/dashboard/index.html.twig', [
            'stats' => [
                'users' => $userRepository->count([]),
                'content' => $contentRepository->count([]),
                'plans' => $coachingPlanRepository->count([]),
                'exercises' => $exerciseRepository->count([]),
                'sessions' => $sessionRepository->count([]),
                'feedback' => $feedbackRepository->count([]),
                'comments' => $commentRepository->count([]),
            ],
        ]);
    }
}
