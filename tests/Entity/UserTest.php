<?php

namespace App\Tests\Entity;

use App\Entity\User;
use PHPUnit\Framework\TestCase;

final class UserTest extends TestCase
{
    public function testCoachRequiresManualApprovalButPatientDoesNot(): void
    {
        $coach = new User();
        $coach->setRole('COACH');

        $patient = new User();
        $patient->setRole('PATIENT');

        self::assertTrue($coach->requiresManualApproval());
        self::assertFalse($patient->requiresManualApproval());
    }
}
