<?php

namespace App\Tests\Service;

use App\Service\DynamicRoomTokenService;
use PHPUnit\Framework\TestCase;

class DynamicRoomTokenServiceTest extends TestCase
{
    public function testIssueAndValidateRoundTrip(): void
    {
        $service = new DynamicRoomTokenService('test-secret');

        $token = $service->issue('room-1', 12, 'THERAPIST', ['displayName' => 'Dr Smith']);
        $payload = $service->validate($token, 'room-1');

        $this->assertNotNull($payload);
        $this->assertSame('room-1', $payload['roomId']);
        $this->assertSame(12, $payload['userId']);
        $this->assertSame('THERAPIST', $payload['role']);
        $this->assertSame('Dr Smith', $payload['displayName']);
        $this->assertGreaterThanOrEqual(time(), $payload['exp']);
    }

    public function testValidateRejectsTamperedTokens(): void
    {
        $service = new DynamicRoomTokenService('test-secret');

        $token = $service->issue('room-1', 12, 'PATIENT');
        $parts = explode('.', $token);
        $tamperedToken = $parts[0] . '.invalid-signature';

        $this->assertNull($service->validate($tamperedToken));
    }

    public function testValidateRejectsExpiredAndWrongRoomTokens(): void
    {
        $service = new DynamicRoomTokenService('test-secret');

        $expiredToken = $service->issue('room-1', 12, 'PATIENT', [], -5);
        $validToken = $service->issue('room-1', 12, 'PATIENT');

        $this->assertNull($service->validate($expiredToken));
        $this->assertNull($service->validate($validToken, 'room-2'));
    }
}
