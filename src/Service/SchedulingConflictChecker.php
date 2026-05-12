<?php

namespace App\Service;

use App\Entity\TherapySession;
use App\Exception\SchedulingConflictException;
use App\Service\Scheduling\SchedulingEngine;

/**
 * Validates that a therapy session does not overlap any existing sessions
 * for the same therapist or the same patient.
 *
 * Overlap condition (exclusive-end interval logic):
 *   new_start < existing_end  AND  new_end > existing_start
 *
 * This means back-to-back sessions (one ends exactly when the next starts)
 * are ALLOWED.
 */
class SchedulingConflictChecker
{
    public function __construct(
        private readonly SchedulingEngine $schedulingEngine,
    ) {}

    /**
     * @throws SchedulingConflictException
     */
    public function assertNoConflict(TherapySession $session): void
    {
        $this->schedulingEngine->assertNoConflict($session);
    }
}
