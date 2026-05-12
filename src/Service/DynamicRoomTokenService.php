<?php

namespace App\Service;

class DynamicRoomTokenService
{
    public function __construct(
        private readonly string $appSecret,
    ) {}

    /**
     * @param array<string, mixed> $claims
     */
    public function issue(string $roomId, int $userId, string $role, array $claims = [], int $ttlSeconds = 1800): string
    {
        $payload = array_merge($claims, [
            'roomId' => $roomId,
            'userId' => $userId,
            'role' => $role,
            'iat' => time(),
            'exp' => time() + $ttlSeconds,
        ]);

        $encoded = $this->base64UrlEncode(json_encode($payload, JSON_THROW_ON_ERROR));

        return $encoded . '.' . hash_hmac('sha256', $encoded, $this->appSecret);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function validate(string $token, ?string $expectedRoomId = null): ?array
    {
        $parts = explode('.', $token);

        if (count($parts) !== 2) {
            return null;
        }

        [$encoded, $signature] = $parts;
        $expectedSignature = hash_hmac('sha256', $encoded, $this->appSecret);

        if (!hash_equals($expectedSignature, $signature)) {
            return null;
        }

        $json = base64_decode(strtr($encoded, '-_', '+/'), true);
        if ($json === false) {
            return null;
        }

        $payload = json_decode($json, true);
        if (!is_array($payload)) {
            return null;
        }

        if ((int) ($payload['exp'] ?? 0) < time()) {
            return null;
        }

        if ($expectedRoomId !== null && ($payload['roomId'] ?? null) !== $expectedRoomId) {
            return null;
        }

        return $payload;
    }

    private function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
