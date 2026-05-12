<?php

namespace App\Service;

use App\Entity\User;
use App\Repository\SessionFeedbackRepository;
use App\Repository\TherapySessionRepository;
use App\Repository\UserRepository;

class TherapistMatchingService
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly TherapySessionRepository $sessions,
        private readonly SessionFeedbackRepository $feedbacks,
        private readonly UserProfileCompletionService $profileCompletion,
    ) {
    }

    /**
     * @return array<int, array{therapist: User, score: int, rating: ?float, completed_sessions: int, profile_score: int, fit_label: string, summary: string, strengths: string[]}>
     */
    public function recommendForPatient(User $patient, int $limit = 3): array
    {
        if (!$patient->isPatient()) {
            return [];
        }

        $matches = [];

        foreach ($this->users->findApprovedTherapists() as $therapist) {
            $rating = $this->feedbacks->getAverageRatingForTherapist($therapist->getId() ?? 0);
            $completedSessions = $this->sessions->count([
                'psychologist' => $therapist,
                'sessionStatus' => 'Completed',
            ]);
            $profile = $this->profileCompletion->evaluate($therapist);

            $score = 35;
            $strengths = [];
            $preference = $patient->getPreferredTherapistGender();

            if ($preference === null || $preference === '' || $preference === 'No Preference') {
                $score += 12;
                $strengths[] = 'Broad compatibility because no therapist gender preference is limiting the shortlist.';
            } elseif ($therapist->getGender() === $preference) {
                $score += 20;
                $strengths[] = sprintf('Aligned with the preferred therapist gender: %s.', $preference);
            }

            $ageGap = $patient->getAge() !== null && $therapist->getAge() !== null
                ? abs($patient->getAge() - $therapist->getAge())
                : null;

            if ($ageGap !== null) {
                if ($ageGap <= 7) {
                    $score += 10;
                    $strengths[] = 'Comparable age range may support stronger rapport and communication comfort.';
                } elseif ($ageGap <= 15) {
                    $score += 5;
                    $strengths[] = 'Reasonably close age range for relatable guidance.';
                }
            }

            if ($therapist->getSpecialization() !== null && $patient->getProfileBio() !== null) {
                $specialization = strtolower($therapist->getSpecialization());
                $bio = strtolower($patient->getProfileBio());

                if (str_contains($bio, $specialization)) {
                    $score += 20;
                    $strengths[] = 'Specialization directly reflects the support needs described in the patient profile.';
                } elseif ($this->sharesKeyword($bio, $specialization)) {
                    $score += 10;
                    $strengths[] = 'Specialization is closely aligned with the themes identified in the patient profile.';
                }
            }

            if ($rating !== null) {
                $score += (int) round($rating * 6);
                $strengths[] = sprintf('Strong platform rating of %s/5 from prior feedback.', number_format($rating, 1));
            }

            if ($completedSessions > 0) {
                $score += min($completedSessions * 2, 12);
                $strengths[] = sprintf('%d completed session%s delivered on the platform.', $completedSessions, $completedSessions > 1 ? 's' : '');
            }

            $score += (int) floor($profile['score'] / 10);
            $strengths[] = sprintf('Professional profile completeness is %d%%.', $profile['score']);

            $finalScore = min($score, 100);

            $matches[] = [
                'therapist' => $therapist,
                'score' => $finalScore,
                'rating' => $rating,
                'completed_sessions' => $completedSessions,
                'profile_score' => $profile['score'],
                'fit_label' => $this->resolveFitLabel($finalScore),
                'summary' => $this->buildRecommendationSummary($therapist, $finalScore, $rating, $completedSessions, $profile['score']),
                'strengths' => array_slice(array_unique($strengths), 0, 3),
            ];
        }

        usort($matches, static function (array $left, array $right): int {
            return $right['score'] <=> $left['score'];
        });

        return array_slice($matches, 0, $limit);
    }

    private function sharesKeyword(string $bio, string $specialization): bool
    {
        $keywords = array_filter(array_map('trim', preg_split('/[\s,\/-]+/', $specialization) ?: []), static fn (string $part): bool => strlen($part) >= 4);

        foreach ($keywords as $keyword) {
            if (str_contains($bio, $keyword)) {
                return true;
            }
        }

        return false;
    }

    private function resolveFitLabel(int $score): string
    {
        return match (true) {
            $score >= 85 => 'Strong Fit',
            $score >= 70 => 'Good Fit',
            $score >= 55 => 'Promising Fit',
            default => 'Consider Review',
        };
    }

    private function buildRecommendationSummary(User $therapist, int $score, ?float $rating, int $completedSessions, int $profileScore): string
    {
        $specialization = $therapist->getSpecialization() ?: 'general mental wellness support';
        $ratingText = $rating !== null ? number_format($rating, 1) . '/5' : 'not rated yet';

        return sprintf(
            '%s is presented as a %s match with a %d%% compatibility score. The profile emphasizes %s, carries a %d%% profile-completeness level, and shows %d completed session%s with a current rating of %s.',
            $therapist->getName(),
            strtolower($this->resolveFitLabel($score)),
            $score,
            strtolower($specialization),
            $profileScore,
            $completedSessions,
            $completedSessions === 1 ? '' : 's',
            $ratingText
        );
    }
}
