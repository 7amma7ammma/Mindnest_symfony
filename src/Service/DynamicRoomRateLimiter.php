<?php

namespace App\Service;

class DynamicRoomRateLimiter
{
    public function __construct(
        private readonly string $projectDir,
    ) {}

    public function allow(int $userId, int $limit = 10, int $windowSeconds = 300): bool
    {
        $path = $this->projectDir . '/var/dynamic_workadventure_rooms/rate_limits.json';
        $directory = dirname($path);
        if (!is_dir($directory)) {
            mkdir($directory, 0777, true);
        }

        $limits = is_file($path) ? json_decode((string) file_get_contents($path), true) : [];
        $limits = is_array($limits) ? $limits : [];
        $now = time();
        $key = (string) $userId;
        $hits = array_values(array_filter($limits[$key] ?? [], static fn (int $hit): bool => $hit > $now - $windowSeconds));

        if (count($hits) >= $limit) {
            $limits[$key] = $hits;
            file_put_contents($path, json_encode($limits, JSON_PRETTY_PRINT), LOCK_EX);
            return false;
        }

        $hits[] = $now;
        $limits[$key] = $hits;
        file_put_contents($path, json_encode($limits, JSON_PRETTY_PRINT), LOCK_EX);

        return true;
    }
}
