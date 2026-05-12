<?php

namespace App\Controller;

use App\Entity\TherapySession;
use App\Service\SessionQrCodeService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class SessionJoinController extends AbstractController
{
    #[Route('/session/{id}/join', name: 'session_join_qr', methods: ['GET'])]
    public function join(Request $request, TherapySession $session): Response
    {
        $sessionBag = $request->getSession();
        $userId = (int) $sessionBag->get('user_id', 0);
        $role = (string) $sessionBag->get('user_role', '');

        if ($userId <= 0) {
            $sessionBag->set('post_login_redirect', $request->getRequestUri());
            $this->addFlash('info', 'Please log in to join your session.');

            return $this->redirectToRoute('login');
        }

        if ($role === 'THERAPIST' && $session->getPsychologist()?->getId() === $userId) {
            return $this->redirectToRoute('front_therapist_session_show', [
                'id' => $session->getId(),
                'autoJoin' => 1,
            ]);
        }

        if ($role !== 'THERAPIST' && $session->getPatient()?->getId() === $userId) {
            return $this->redirectToRoute('front_session_show', [
                'id' => $session->getId(),
                'autoJoin' => 1,
            ]);
        }

        $this->addFlash('error', 'You are not allowed to join this session.');

        if ($role === 'THERAPIST') {
            return $this->redirectToRoute('front_therapist_dashboard');
        }

        return $this->redirectToRoute('front_session_index');
    }

    #[Route('/session/{id}/join-qr.svg', name: 'session_join_qr_image', methods: ['GET'])]
    public function qrImage(TherapySession $session, SessionQrCodeService $sessionQrCode): Response
    {
        $svg = $sessionQrCode->generateSvg($this->generateUrl('session_join_qr', [
            'id' => $session->getId(),
        ], UrlGeneratorInterface::ABSOLUTE_URL));

        return new Response($svg, Response::HTTP_OK, [
            'Content-Type' => 'image/svg+xml; charset=UTF-8',
            'Cache-Control' => 'public, max-age=300',
        ]);
    }
}
