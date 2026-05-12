<?php

namespace App\Service;

use App\Entity\User;

class UserProfileCompletionService
{
    /**
     * @return array{
     *     score:int,
     *     completed:int,
     *     total:int,
     *     missing:list<string>
     * }
     */
    public function evaluate(User $user): array
    {
        $checks = [
            'Full name' => $user->getName() !== '',
            'Email address' => $user->getEmail() !== '',
            'Age' => $user->getAge() !== null,
            'Gender' => $user->getGender() !== null,
            'Profile bio' => $user->getProfileBio() !== null && trim($user->getProfileBio()) !== '',
            'Profile photo' => $user->getProfilePhotoName() !== null && $user->getProfilePhotoName() !== '',
        ];

        if ($user->isPatient()) {
            $checks['Therapist preference'] = $user->getPreferredTherapistGender() !== null && $user->getPreferredTherapistGender() !== '';
        }

        if ($user->isTherapist() || $user->isCoach()) {
            $checks['Specialization'] = $user->getSpecialization() !== null && trim($user->getSpecialization()) !== '';
            $checks['Verification document'] = $user->getVerificationDocumentName() !== null && $user->getVerificationDocumentName() !== '';
            $checks['Admin approval'] = $user->getVerificationStatus() === User::VERIFICATION_APPROVED;
        }

        $total = count($checks);
        $completed = count(array_filter($checks));
        $missing = [];

        foreach ($checks as $label => $done) {
            if (!$done) {
                $missing[] = $label;
            }
        }

        return [
            'score' => (int) round(($completed / $total) * 100),
            'completed' => $completed,
            'total' => $total,
            'missing' => $missing,
        ];
    }
}
