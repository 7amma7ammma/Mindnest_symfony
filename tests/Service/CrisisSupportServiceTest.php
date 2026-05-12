<?php

namespace App\Tests\Service;

use App\Service\CrisisSupportService;
use PHPUnit\Framework\TestCase;

class CrisisSupportServiceTest extends TestCase
{
    public function testAnalyzeFlagsHighRiskSignals(): void
    {
        $service = new CrisisSupportService();

        $result = $service->analyze('I feel hopeless and want to die.');

        $this->assertTrue($result['flagged']);
        $this->assertSame('high', $result['severity']);
        $this->assertContains('want to die', $result['matches']);
        $this->assertStringContainsString('immediate emotional risk', $result['message']);
        $this->assertCount(3, $result['resources']);
    }

    public function testAnalyzeFallsBackToMediumSignalsWhenNoHighRiskExists(): void
    {
        $service = new CrisisSupportService();

        $result = $service->analyze('I feel numb and empty inside today.');

        $this->assertTrue($result['flagged']);
        $this->assertSame('medium', $result['severity']);
        $this->assertSame(['numb', 'empty inside'], $result['matches']);
        $this->assertStringContainsString('emotional distress', $result['message']);
    }

    public function testAnalyzeReturnsNeutralResultWhenNoSignalsArePresent(): void
    {
        $service = new CrisisSupportService();

        $result = $service->analyze('Today was steady and I finished my walk.');

        $this->assertFalse($result['flagged']);
        $this->assertSame('none', $result['severity']);
        $this->assertSame([], $result['matches']);
        $this->assertSame([], $result['resources']);
        $this->assertSame('No crisis signals detected.', $result['message']);
    }
}
