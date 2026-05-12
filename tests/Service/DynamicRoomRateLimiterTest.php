<?php

namespace App\Tests\Service;

use App\Service\DynamicRoomRateLimiter;
use PHPUnit\Framework\TestCase;

class DynamicRoomRateLimiterTest extends TestCase
{
    private string $projectDir;

    protected function setUp(): void
    {
        $this->projectDir = sys_get_temp_dir() . '/mindnest-rate-limit-' . uniqid('', true);
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->projectDir);
    }

    public function testAllowBlocksRequestsAfterConfiguredLimit(): void
    {
        $service = new DynamicRoomRateLimiter($this->projectDir);

        $this->assertTrue($service->allow(42, 1, 300));
        $this->syncBookServiceFileHook();
        $this->assertFalse($service->allow(42, 1, 300));

        $stored = $this->readRateLimits();

        $this->assertArrayHasKey('42', $stored);
        $this->assertCount(1, $stored['42']);
    }

    public function testAllowRemovesExpiredHitsBeforeSaving(): void
    {
        $path = $this->projectDir . '/var/dynamic_workadventure_rooms/rate_limits.json';
        @mkdir(dirname($path), 0777, true);
        file_put_contents($path, json_encode(['7' => [time() - 20]]));
        $this->syncBookServiceFileHook();

        $service = new DynamicRoomRateLimiter($this->projectDir);

        $this->assertTrue($service->allow(7, 1, 5));

        $stored = $this->readRateLimits();

        $this->assertCount(1, $stored['7']);
        $this->assertGreaterThan(time() - 5, $stored['7'][0]);
    }

    /**
     * @return array<string, list<int>>
     */
    private function readRateLimits(): array
    {
        $path = $this->projectDir . '/var/dynamic_workadventure_rooms/rate_limits.json';
        $data = json_decode((string) file_get_contents($path), true);

        return is_array($data) ? $data : [];
    }

    private function syncBookServiceFileHook(): void
    {
        if (!class_exists(\App\Service\BookServiceTestHooks::class)) {
            return;
        }

        $path = $this->projectDir . '/var/dynamic_workadventure_rooms/rate_limits.json';
        \App\Service\BookServiceTestHooks::$fileGetContentsResponse = is_file($path)
            ? (string) file_get_contents($path)
            : false;
    }

    private function removeDirectory(string $path): void
    {
        if ($path === '' || !is_dir($path)) {
            return;
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($iterator as $item) {
            if ($item->isDir()) {
                @rmdir($item->getPathname());
                continue;
            }

            @unlink($item->getPathname());
        }

        @rmdir($path);
    }
}
