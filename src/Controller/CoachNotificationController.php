<?php

namespace App\Controller;

use App\Repository\CoachNotificationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class CoachNotificationController extends AbstractController
{
    #[Route('/frontoffice/coach-notifications/read-all', name: 'front_coach_notifications_read_all', methods: ['POST'])]
    public function readAll(
        Request $request,
        CoachNotificationRepository $coachNotificationRepository,
        EntityManagerInterface $entityManager
    ): Response {
        $session = $request->getSession();

        if (!$session->get('user_id') || (string) $session->get('user_role', '') !== 'COACH') {
            return $this->redirectToRoute('login');
        }

        if (!$this->isCsrfTokenValid('coach_notifications_read_all', (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Invalid notification request.');

            return $this->redirect((string) $request->request->get('redirect', $this->generateUrl('front_about')));
        }

        $updated = $coachNotificationRepository->markAllAsReadForCoach((int) $session->get('user_id'));
        if ($updated > 0) {
            $entityManager->clear();
            $this->addFlash('success', 'Notifications marked as read.');
        }

        return $this->redirect((string) $request->request->get('redirect', $this->generateUrl('front_about')));
    }
}
