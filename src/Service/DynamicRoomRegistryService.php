<?php

namespace App\Service;

use Psr\Log\LoggerInterface;

class DynamicRoomRegistryService
{
    private const ALLOWED_TYPES = ['peer-support', 'community', 'session', 'event', 'therapist-moderated'];

    public function __construct(
        private readonly string $projectDir,
        private readonly string $workAdventureBaseUrl,
        private readonly string $defaultMapUrl,
        private readonly LoggerInterface $logger,
    ) {}

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function createOrReuse(array $payload, int $creatorId, string $creatorRole): array
    {
        $type = $this->sanitizeChoice((string) ($payload['type'] ?? 'peer-support'), self::ALLOWED_TYPES, 'peer-support');
        $sessionId = $this->sanitizeSegment((string) ($payload['sessionId'] ?? 'general'));
        $roomId = $this->sanitizeSegment((string) ($payload['roomId'] ?? $type . '-' . $sessionId));
        $mapUrl = $this->sanitizeUrl((string) ($payload['mapUrl'] ?? $payload['map_url'] ?? $this->defaultMapUrl));

        if ($mapUrl === '') {
            $mapUrl = rtrim($this->workAdventureBaseUrl, '/');
        }

        $room = [
            'roomId' => $roomId,
            'type' => $type,
            'sessionId' => $sessionId,
            'topic' => $this->sanitizeText((string) ($payload['topic'] ?? $type), 80),
            'roomName' => $this->sanitizeText((string) ($payload['roomName'] ?? $this->humanizeRoomName($type, $sessionId)), 90),
            'createdBy' => $creatorId,
            'createdByRole' => $creatorRole,
            'createdAt' => (new \DateTimeImmutable())->format(\DateTimeInterface::ATOM),
            'expiresAt' => (new \DateTimeImmutable('+6 hours'))->format(\DateTimeInterface::ATOM),
            'status' => 'active',
            'moderators' => array_values(array_unique(array_map('intval', $payload['moderators'] ?? []))),
            'features' => $this->normalizeFeatures($payload['features'] ?? []),
            'permissions' => $this->normalizePermissions($type, $creatorRole),
            'mapUrl' => $mapUrl,
        ];

        $rooms = $this->readAll();
        $rooms[$roomId] = array_merge($rooms[$roomId] ?? [], $room);
        $this->writeAll($rooms);

        $this->logger->info('[DynamicRooms] Room created or reused.', [
            'roomId' => $roomId,
            'type' => $type,
            'creatorId' => $creatorId,
            'mapUrl' => $mapUrl,
        ]);

        return $rooms[$roomId];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(string $roomId): ?array
    {
        $rooms = $this->readAll();
        $room = $rooms[$this->sanitizeSegment($roomId)] ?? null;

        return is_array($room) ? $room : null;
    }

    /**
     * @param array<string, mixed> $room
     * @param array<string, mixed> $player
     * @return array<string, mixed>
     */
    public function config(array $room, array $player): array
    {
        return [
            'roomName' => $room['roomName'],
            'roomId' => $room['roomId'],
            'sessionId' => $room['sessionId'] ?? null,
            'mapUrl' => $room['mapUrl'],
            'player' => [
                'displayName' => $this->sanitizeText((string) ($player['displayName'] ?? 'MindNest user'), 60),
                'avatar' => [
                    'variant' => $this->sanitizeText((string) ($player['avatar']['variant'] ?? 'workadventure-default'), 40),
                    'color' => $this->sanitizeText((string) ($player['avatar']['color'] ?? '#10b981'), 20),
                ],
                'role' => $player['role'] ?? 'PATIENT',
                'permissions' => $room['permissions'] ?? [],
            ],
            'allowedFeatures' => $room['features'] ?? [],
            'moderators' => $room['moderators'] ?? [],
            'expiresAt' => $room['expiresAt'] ?? null,
        ];
    }

    public function redirectUrl(string $roomId, string $accessToken): string
    {
        $room = $this->find($roomId);
        $mapUrl = (string) ($room['mapUrl'] ?? $this->defaultMapUrl);

        if ($mapUrl === '') {
            return rtrim($this->workAdventureBaseUrl, '/') . '#access_token=' . rawurlencode($accessToken);
        }

        if (str_contains($mapUrl, '/_/global/') || str_contains($mapUrl, '/@/')) {
            return $this->appendToken($mapUrl, $accessToken);
        }

        $mapLocation = preg_replace('#^https?://#', '', $mapUrl) ?: $mapUrl;

        return rtrim($this->workAdventureBaseUrl, '/') . '/_/global/' . $mapLocation . '#access_token=' . rawurlencode($accessToken);
    }

    private function appendToken(string $url, string $accessToken): string
    {
        $separator = str_contains($url, '#') ? '&' : '#';

        return $url . $separator . 'access_token=' . rawurlencode($accessToken);
    }

    /**
     * @return array<string, mixed>
     */
    private function normalizeFeatures(mixed $features): array
    {
        return array_merge([
            'chat' => true,
            'video' => true,
            'audio' => true,
            'privateAreas' => true,
            'moderators' => true,
        ], is_array($features) ? array_map('boolval', $features) : []);
    }

    /**
     * @return array<string, bool>
     */
    private function normalizePermissions(string $type, string $role): array
    {
        return [
            'canChat' => true,
            'canUseVideo' => true,
            'canEnterPrivateAreas' => true,
            'canModerate' => in_array($role, ['THERAPIST', 'ADMIN'], true) || $type === 'therapist-moderated',
            'canInvite' => $role !== 'PATIENT',
        ];
    }

    /**
     * @param list<string> $allowed
     */
    private function sanitizeChoice(string $value, array $allowed, string $default): string
    {
        return in_array($value, $allowed, true) ? $value : $default;
    }

    private function sanitizeSegment(string $value): string
    {
        $value = strtolower(trim($value));
        $value = preg_replace('/[^a-z0-9_-]+/', '-', $value) ?: 'room';

        return trim($value, '-') ?: 'room';
    }

    private function sanitizeText(string $value, int $max): string
    {
        $value = trim(strip_tags($value));
        $value = preg_replace('/\s+/', ' ', $value) ?: '';

        return mb_substr($value, 0, $max);
    }

    private function sanitizeUrl(string $value): string
    {
        $value = trim($value);

        if ($value === '') {
            return '';
        }

        return filter_var($value, FILTER_VALIDATE_URL) ? $value : '';
    }

    private function humanizeRoomName(string $type, string $sessionId): string
    {
        return ucwords(str_replace('-', ' ', $type)) . ' Room ' . $sessionId;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function readAll(): array
    {
        $path = $this->path();
        if (!is_file($path)) {
            return [];
        }

        $data = json_decode((string) file_get_contents($path), true);

        return is_array($data) ? $data : [];
    }

    /**
     * @param array<string, array<string, mixed>> $rooms
     */
    private function writeAll(array $rooms): void
    {
        $path = $this->path();
        $directory = dirname($path);
        if (!is_dir($directory)) {
            mkdir($directory, 0777, true);
        }

        file_put_contents($path, json_encode($rooms, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
    }

    private function path(): string
    {
        return $this->projectDir . '/var/dynamic_workadventure_rooms/rooms.json';
    }
}
