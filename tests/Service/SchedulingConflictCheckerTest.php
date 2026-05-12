<?php

namespace App\Tests\Service;

use App\Entity\TherapySession;
use App\Exception\SchedulingConflictException;
use App\Service\Scheduling\SchedulingEngine;
use App\Service\SchedulingConflictChecker;
use PHPUnit\Framework\TestCase;

class SchedulingConflictCheckerTest extends TestCase
{
    public function testAssertNoConflictDelegatesToSchedulingEngine(): void
    {
        $session = new TherapySession();
        $engine = $this->createMock(SchedulingEngine::class);

        $engine
            ->expects($this->once())
            ->method('assertNoConflict')
            ->with($session);

        $checker = new SchedulingConflictChecker($engine);

        $checker->assertNoConflict($session);
    }

    public function testAssertNoConflictBubblesSchedulingExceptions(): void
    {
        $session = new TherapySession();
        $engine = $this->createMock(SchedulingEngine::class);

        $engine
            ->method('assertNoConflict')
            ->willThrowException(new SchedulingConflictException('Conflict found.'));

        $checker = new SchedulingConflictChecker($engine);

        $this->expectException(SchedulingConflictException::class);
        $checker->assertNoConflict($session);
    }
}
