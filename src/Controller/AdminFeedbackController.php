<?php

namespace App\Controller;

use App\Entity\SessionFeedback;
use App\Repository\SessionFeedbackRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/backoffice/feedback')]
class AdminFeedbackController extends AbstractController
{
    #[Route('', name: 'back_feedback_index', methods: ['GET'])]
    public function index(Request $request, SessionFeedbackRepository $feedbacks): Response
    {
        if ($guard = $this->requireAdmin($request)) {
            return $guard;
        }

        $search = trim((string) $request->query->get('search', ''));
        $minRating = (string) $request->query->get('min_rating', '');
        $maxRating = (string) $request->query->get('max_rating', '');
        $focusId = (int) $request->query->get('focus', 0);

        $results = $feedbacks->findAdminFiltered($search, $minRating, $maxRating);
        $selectedFeedback = null;

        foreach ($results as $candidate) {
            if ($candidate->getId() === $focusId) {
                $selectedFeedback = $candidate;
                break;
            }
        }

        if ($selectedFeedback === null) {
            $selectedFeedback = $results[0] ?? null;
        }

        return $this->render('back_office/session_feedback/index.html.twig', [
            'feedbacks' => $results,
            'selectedFeedback' => $selectedFeedback,
            'search' => $search,
            'minRating' => $minRating,
            'maxRating' => $maxRating,
            'avgRating' => $feedbacks->getAverageRating(),
            'stats' => [
                'total' => count($results),
                'low' => count(array_filter($results, static function (SessionFeedback $feedback): bool {
                    $rating = $feedback->getRating();

                    return $rating !== null && $rating > 0 && $rating <= 2;
                })),
                'high' => count(array_filter($results, static function (SessionFeedback $feedback): bool {
                    $rating = $feedback->getRating();

                    return $rating !== null && $rating >= 4;
                })),
            ],
        ]);
    }

    #[Route('/{id}/delete', name: 'back_feedback_delete', methods: ['POST'])]
    public function delete(Request $request, SessionFeedback $feedback, EntityManagerInterface $entityManager): Response
    {
        if ($guard = $this->requireAdmin($request)) {
            return $guard;
        }

        if ($this->isCsrfTokenValid('back_delete_feedback_' . $feedback->getId(), (string) $request->request->get('_token'))) {
            $entityManager->remove($feedback);
            $entityManager->flush();
            $this->addFlash('success', 'Feedback deleted.');
        } else {
            $this->addFlash('error', 'Invalid delete request.');
        }

        return $this->redirectToRoute('back_feedback_index');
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
            'THERAPIST' => $this->redirectToRoute('front_therapist_dashboard'),
            default => $this->redirectToRoute('front_content_index'),
        };
    }
}
