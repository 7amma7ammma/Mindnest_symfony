<?php

namespace App\Controller;

use App\Repository\JournalRepository;
use App\Repository\QuizRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/frontoffice/journal-quiz')]
class MyWorkController extends AbstractController
{
    #[Route('', name: 'front_journal_quiz_index', methods: ['GET'])]
    public function index(Request $request, JournalRepository $journalRepository, QuizRepository $quizRepository): Response
    {
        if ($guard = $this->requireFrontUser($request)) {
            return $guard;
        }

        return $this->render('front_office/work/index.html.twig', [
            'journalCount' => $journalRepository->count([]),
            'quizCount' => $quizRepository->count([]),
            'questionCount' => $quizRepository->countAllQuestions(),
            'moodBreakdown' => array_slice($journalRepository->getMoodBreakdown(), 0, 5),
            'latestJournals' => $journalRepository->findBy([], ['date' => 'DESC', 'id' => 'DESC'], 3),
            'latestQuizzes' => array_slice($quizRepository->findForIndex(null, 'newest'), 0, 3),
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
}
