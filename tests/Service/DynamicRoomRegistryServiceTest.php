<?php

namespace App\Tests\Service;

use App\Service\DynamicRoomRegistryService;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class DynamicRoomRegistryServiceTest extends TestCase
{
    private string $projectDir;

    protected function setUp(): void
    {
        $this->projectDir = sys_get_temp_dir() . '/mindnest-room-registry-' . uniqid('', true);
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->projectDir);
    }

    public function testCreateOrReuseSanitizesPayloadAndStoresRoom(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger
            ->expects($this->once())
            ->method('info')
            ->with(
                $this->stringContains('Room created or reused'),
                $this->callback(fn (array $context): bool => $context['roomId'] === 'group-one')
            );

        $service = new DynamicRoomRegistryService(
            $this->projectDir,
            'https://wa.example',
            'https://maps.example/default.tmj',
            $logger
        );

        $room = $service->createOrReuse([
            'type' => 'invalid-type',
            'sessionId' => ' Session 1 ',
            'roomId' => 'Group <One>',
            'topic' => '<b>Support Circle</b>',
            'moderators' => ['4', 4, '8'],
            'features' => ['video' => false, 'chat' => 1],
            'mapUrl' => 'not-a-url',
        ], 99, 'THERAPIST');
        $this->syncBookServiceFileHook();

        $storedRoom = $service->find('group-one');
        $config = $service->config($room, [
            'displayName' => ' Alex <script>',
            'avatar' => ['variant' => 'calm', 'color' => '#123456'],
            'role' => 'PATIENT',
        ]);

        $this->assertSame('peer-support', $room['type']);
        $this->assertSame('session-1', $room['sessionId']);
        $this->assertSame('group-one', $room['roomId']);
        $this->assertSame('Support Circle', $room['topic']);
        $this->assertSame('https://wa.example', $room['mapUrl']);
        $this->assertSame([4, 8], $room['moderators']);
        $this->assertTrue($room['permissions']['canModerate']);
        $this->assertFalse($room['features']['video']);

        $this->assertNotNull($storedRoom);
        $this->assertSame('Alex', $config['player']['displayName']);
        $this->assertSame('PATIENT', $config['player']['role']);
        $this->assertSame('group-one', $config['roomId']);
    }

    public function testRedirectUrlAppendsTokenForExistingGlobalMap(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->method('info');

        $service = new DynamicRoomRegistryService(
            $this->projectDir,
            'https://wa.example',
            'https://maps.example/default.tmj',
            $logger
        );

        $room = $service->createOrReuse([
            'roomId' => 'therapy-room',
            'map_url' => 'https://wa.example/_/global/maps.example.com/custom.tmj',
        ], 12, 'ADMIN');
        $this->syncBookServiceFileHook();

        $this->assertSame('https://wa.example/_/global/maps.example.com/custom.tmj', $room['mapUrl']);

        $redirectUrl = $service->redirectUrl('therapy-room', 'token-123');

        $this->assertSame(
            'https://wa.example/_/global/maps.example.com/custom.tmj#access_token=token-123',
            $redirectUrl
        );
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

    private function syncBookServiceFileHook(): void
    {
        if (!class_exists(\App\Service\BookServiceTestHooks::class)) {
            return;
        }

        $path = $this->projectDir . '/var/dynamic_workadventure_rooms/rooms.json';
        \App\Service\BookServiceTestHooks::$fileGetContentsResponse = is_file($path)
            ? (string) file_get_contents($path)
            : false;
    }
}
