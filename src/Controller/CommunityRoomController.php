<?php

namespace App\Controller;

use App\Service\DynamicRoomRegistryService;
use App\Service\DynamicRoomTokenService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class CommunityRoomController extends AbstractController
{
    #[Route('/frontoffice/community-room', name: 'front_community_room', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('front_office/community_room/index.html.twig');
    }

    #[Route('/frontoffice/community-room/join', name: 'front_community_room_join', methods: ['POST'])]
    public function join(Request $request, DynamicRoomRegistryService $rooms, DynamicRoomTokenService $tokens): Response
    {
        $userId = $request->getSession()->get('user_id');
        if (!$userId) {
            return $this->redirectToRoute('login');
        }

        $room = $rooms->createOrReuse([
            'type' => 'peer-support',
            'sessionId' => $request->request->get('room_key', 'general'),
            'roomName' => $request->request->get('room_name', 'MindNest Peer Support Lounge'),
            'topic' => $request->request->get('topic', 'peer support'),
            'mapUrl' => $request->request->get('map_url', ''),
        ], (int) $userId, (string) ($request->getSession()->get('user_role') ?? 'PATIENT'));

        $token = $tokens->issue((string) $room['roomId'], (int) $userId, (string) ($request->getSession()->get('user_role') ?? 'PATIENT'), [
            'displayName' => (string) ($request->getSession()->get('user_name') ?? 'MindNest user'),
        ]);

        return $this->redirect($rooms->redirectUrl((string) $room['roomId'], $token));
    }
}
