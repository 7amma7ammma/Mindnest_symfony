<?php

namespace App\Tests\Service;

use App\Entity\User;
use App\Service\UserProfileCompletionService;
use PHPUnit\Framework\TestCase;

class UserProfileCompletionServiceTest extends TestCase
{
    public function testEvaluateReturnsFullScoreForCompletePatientProfile(): void
    {
        $user = (new User())
            ->setRole('PATIENT')
            ->setName('Alice')
            ->setEmail('alice@example.com')
            ->setAge(30)
            ->setGender('Female')
            ->setProfileBio('Patient profile bio')
            ->setProfilePhotoName('alice.jpg')
            ->setPreferredTherapistGender('No Preference');

        $service = new UserProfileCompletionService();

        $result = $service->evaluate($user);

        $this->assertSame(100, $result['score']);
        $this->assertSame(7, $result['completed']);
        $this->assertSame(7, $result['total']);
        $this->assertSame([], $result['missing']);
    }

    public function testEvaluateHighlightsTherapistSpecificMissingFields(): void
    {
        $user = (new User())
            ->setRole('THERAPIST')
            ->setName('Dr Reed')
            ->setEmail('reed@example.com')
            ->setAge(41)
            ->setGender('Male')
            ->setProfileBio('Therapist bio')
            ->setProfilePhotoName('reed.jpg')
            ->setSpecialization('Anxiety')
            ->setVerificationStatus(User::VERIFICATION_PENDING);

        $service = new UserProfileCompletionService();

        $result = $service->evaluate($user);

        $this->assertSame(78, $result['score']);
        $this->assertSame(7, $result['completed']);
        $this->assertSame(9, $result['total']);
        $this->assertSame(
            ['Verification document', 'Admin approval'],
            $result['missing']
        );
    }
}
