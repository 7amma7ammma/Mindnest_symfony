<?php

namespace App\Controller;

use App\Service\DynamicRoomRateLimiter;
use App\Service\DynamicRoomRegistryService;
use App\Service\DynamicRoomTokenService;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/rooms')]
class DynamicRoomsController extends AbstractController
{
    public function __construct(
        private readonly DynamicRoomRegistryService $rooms,
        private readonly DynamicRoomTokenService $tokens,
        private readonly DynamicRoomRateLimiter $rateLimiter,
        private readonly LoggerInterface $logger,
    ) {}

    #[Route('/create', name: 'api_rooms_create', methods: ['POST', 'OPTIONS'])]
    public function create(Request $request): JsonResponse
    {
        if ($request->isMethod('OPTIONS')) {
            return $this->corsJson([]);
        }

        $user = $this->currentUser($request);
        if ($user === null) {
            $this->logger->warning('[DynamicRooms] Unauthorized create request.');
            return $this->corsJson(['error' => 'unauthorized', 'message' => 'You must be signed in to create a room.'], Response::HTTP_UNAUTHORIZED);
        }

        if (!$this->rateLimiter->allow($user['id'])) {
            return $this->corsJson(['error' => 'rate_limited', 'message' => 'Too many room creation attempts. Try again shortly.'], Response::HTTP_TOO_MANY_REQUESTS);
        }

        $payload = $this->jsonPayload($request);
        if ($payload === null) {
            return $this->corsJson(['error' => 'invalid_payload', 'message' => 'Expected a valid JSON object.'], Response::HTTP_BAD_REQUEST);
        }

        try {
            $room = $this->rooms->createOrReuse($payload, $user['id'], $user['role']);
            $token = $this->tokens->issue((string) $room['roomId'], $user['id'], $user['role'], [
                'displayName' => $user['name'],
            ]);
            $config = $this->rooms->config($room, [
                'displayName' => $user['name'],
                'role' => $user['role'],
                'avatar' => $payload['avatar'] ?? [],
            ]);

            return $this->corsJson([
                'roomId' => $room['roomId'],
                'accessToken' => $token,
                'config' => $config,
                'redirectUrl' => $this->rooms->redirectUrl((string) $room['roomId'], $token),
            ], Response::HTTP_CREATED);
        } catch (\Throwable $exception) {
            $this->logger->error('[DynamicRooms] Room creation failed.', ['exception' => $exception]);
            return $this->corsJson(['error' => 'room_creation_failed', 'message' => 'The room could not be created right now.'], Response::HTTP_BAD_GATEWAY);
        }
    }

    #[Route('/join', name: 'api_rooms_join', methods: ['POST', 'OPTIONS'])]
    public function join(Request $request): JsonResponse
    {
        if ($request->isMethod('OPTIONS')) {
            return $this->corsJson([]);
        }

        $user = $this->currentUser($request);
        if ($user === null) {
            $this->logger->warning('[DynamicRooms] Unauthorized join request.');
            return $this->corsJson(['error' => 'unauthorized', 'message' => 'You must be signed in to join a room.'], Response::HTTP_UNAUTHORIZED);
        }

        $payload = $this->jsonPayload($request);
        if ($payload === null) {
            return $this->corsJson(['error' => 'invalid_payload', 'message' => 'Expected a valid JSON object.'], Response::HTTP_BAD_REQUEST);
        }

        $roomId = isset($payload['roomId']) ? (string) $payload['roomId'] : null;
        $room = $roomId ? $this->rooms->find($roomId) : null;

        if ($room === null) {
            $room = $this->rooms->createOrReuse($payload, $user['id'], $user['role']);
        }

        $token = $this->tokens->issue((string) $room['roomId'], $user['id'], $user['role'], [
            'displayName' => $user['name'],
        ]);
        $config = $this->rooms->config($room, [
            'displayName' => $user['name'],
            'role' => $user['role'],
            'avatar' => $payload['avatar'] ?? [],
        ]);

        $this->logger->info('[DynamicRooms] User joined room.', ['roomId' => $room['roomId'], 'userId' => $user['id']]);

        return $this->corsJson([
            'roomId' => $room['roomId'],
            'accessToken' => $token,
            'config' => $config,
            'redirectUrl' => $this->rooms->redirectUrl((string) $room['roomId'], $token),
        ]);
    }

    #[Route('/{id}/config', name: 'api_rooms_config', methods: ['GET', 'OPTIONS'])]
    public function config(string $id, Request $request): JsonResponse
    {
        if ($request->isMethod('OPTIONS')) {
            return $this->corsJson([]);
        }

        $token = (string) $request->query->get('token', '');
        $claims = $this->tokens->validate($token, $id);
        if ($claims === null) {
            $this->logger->warning('[DynamicRooms] Invalid config token.', ['roomId' => $id]);
            return $this->corsJson(['error' => 'invalid_or_expired_token', 'message' => 'Room access token is invalid or expired.'], Response::HTTP_FORBIDDEN);
        }

        $room = $this->rooms->find($id);
        if ($room === null) {
            return $this->corsJson(['error' => 'room_not_found', 'message' => 'Room does not exist.'], Response::HTTP_NOT_FOUND);
        }

        return $this->corsJson($this->rooms->config($room, [
            'displayName' => (string) ($claims['displayName'] ?? 'MindNest user'),
            'role' => (string) ($claims['role'] ?? 'PATIENT'),
        ]));
    }

    #[Route('/{id}/redirect', name: 'api_rooms_redirect', methods: ['GET', 'OPTIONS'])]
    public function redirectToRoom(string $id, Request $request): Response
    {
        if ($request->isMethod('OPTIONS')) {
            return $this->corsJson([]);
        }

        $user = $this->currentUser($request);
        if ($user === null) {
            return $this->redirectToRoute('login');
        }

        $room = $this->rooms->find($id);
        if ($room === null) {
            $this->addFlash('error', 'Room not found.');
            return $this->redirectToRoute('front_session_index');
        }

        $token = (string) $request->query->get('token', '');
        if ($this->tokens->validate($token, $id) === null) {
            $token = $this->tokens->issue($id, $user['id'], $user['role'], ['displayName' => $user['name']]);
        }

        $this->logger->info('[DynamicRooms] Redirecting user to WorkAdventure.', ['roomId' => $id, 'userId' => $user['id']]);

        return new RedirectResponse($this->rooms->redirectUrl($id, $token));
    }

    /**
     * @return array<string, mixed>|null
     */
    private function jsonPayload(Request $request): ?array
    {
        $payload = json_decode($request->getContent(), true);
        return is_array($payload) ? $payload : null;
    }

    /**
     * @return array{id:int,name:string,role:string}|null
     */
    private function currentUser(Request $request): ?array
    {
        $userId = $request->getSession()->get('user_id');
        if (!$userId) {
            return null;
        }

        return [
            'id' => (int) $userId,
            'name' => (string) ($request->getSession()->get('user_name') ?? 'MindNest user'),
            'role' => (string) ($request->getSession()->get('user_role') ?? 'PATIENT'),
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    private function corsJson(array $data, int $status = Response::HTTP_OK): JsonResponse
    {
        $response = new JsonResponse($data, $status);
        $this->addCorsHeaders($response);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }

    private function addCorsHeaders(Response $response): void
    {
        $response->headers->set('Access-Control-Allow-Origin', '*');
        $response->headers->set('Access-Control-Allow-Methods', 'GET, POST, OPTIONS');
        $response->headers->set('Access-Control-Allow-Headers', 'Content-Type, Authorization, X-Requested-With');
    }
}
