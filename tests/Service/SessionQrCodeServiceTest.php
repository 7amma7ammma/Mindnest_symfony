<?php

namespace App\Tests\Service;

use App\Service\SessionQrCodeService;
use PHPUnit\Framework\TestCase;

class SessionQrCodeServiceTest extends TestCase
{
    public function testGenerateSvgReturnsInlineSvgWithoutXmlDeclaration(): void
    {
        $service = new SessionQrCodeService();

        $svg = $service->generateSvg('https://example.com/session/123');

        $this->assertStringStartsWith('<svg', $svg);
        $this->assertStringNotContainsString('<?xml', $svg);
        $this->assertStringContainsString('viewBox=', $svg);
    }
}
