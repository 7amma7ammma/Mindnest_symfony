<?php

namespace App\Service\AI;

use App\Entity\TherapySession;
use App\Entity\User;
use App\Repository\SessionFeedbackRepository;
use App\Repository\TherapySessionRepository;
use App\Repository\UserRepository;
use App\Service\Scheduling\SchedulingEngine;

class TherapistMatchingService
{
    public function __construct(
        private readonly UserRepository $userRepository,
        private readonly TherapySessionRepository $sessionRepository,
        private readonly SessionFeedbackRepository $feedbackRepository,
        private readonly SchedulingEngine $schedulingEngine,
    ) {}

    /**
     * @return array<int, array{
     *     therapist: User,
     *     score: float,
     *     workload_score: float,
     *     availability_score: float,
     *     rating_score: float,
     *     sentiment_score: float,
     *     average_rating: float,
     *     active_patients: int,
     *     summary: string,
     *     next_slot: ?\DateTimeInterface
     * }>
     */
    public function recommendForBooking(
        User $patient,
        ?\DateTimeInterface $desiredStart = null,
        ?int $durationMinutes = null,
        int $limit = 3,
    ): array {
        $therapists = array_values(array_filter(
            $this->userRepository->findByRole('THERAPIST'),
            static fn (User $therapist): bool => $therapist->isActive(),
        ));

        $recommendations = [];

        foreach ($therapists as $therapist) {
            $sessions = $this->sessionRepository->findBy(['psychologist' => $therapist]);
            $feedbacks = $this->feedbackRepository->findForTherapist($therapist->getId() ?? 0);

            $activePatients = count(array_unique(array_filter(array_map(
                static fn (TherapySession $session): ?int => $session->getPatient()?->getId(),
                $sessions,
            ))));

            $workloadScore = max(0.15, 1 - min(1, $activePatients / 18));

            $averageRating = $this->feedbackRepository->getAverageRatingForTherapist($therapist->getId() ?? 0) ?? 4.0;
            $ratingScore = max(0.1, min(1, ($averageRating - 1) / 4));

            $positive = 0;
            $negative = 0;
            foreach ($feedbacks as $feedback) {
                if ($feedback->getSentiment() === 'Positive') {
                    ++$positive;
                } elseif ($feedback->getSentiment() === 'Negative') {
                    ++$negative;
                } elseif ($feedback->getRating() !== null) {
                    if ($feedback->getRating() >= 4) {
                        ++$positive;
                    } elseif ($feedback->getRating() <= 2) {
                        ++$negative;
                    }
                }
            }

            $sentimentScore = 0.65;
            $feedbackVolume = max(1, $positive + $negative);
            if ($positive + $negative > 0) {
                $sentimentScore = max(0.15, min(1, ($positive + 1) / ($feedbackVolume + 1)));
            }

            $availabilityScore = 0.72;
            $nextSlot = null;

            if ($desiredStart !== null && $durationMinutes !== null && $durationMinutes > 0) {
                $probeSession = (new TherapySession())
                    ->setPatient($patient)
                    ->setPsychologist($therapist)
                    ->setSessionDate(\DateTimeImmutable::createFromInterface($desiredStart))
                    ->setDurationMinutes($durationMinutes)
                    ->setSessionStatus('Scheduled');

                try {
                    $this->schedulingEngine->assertNoConflict($probeSession);
                    $availabilityScore = 1.0;
                } catch (\Throwable) {
                    $nextSlot = $this->schedulingEngine->suggestAlternativeSlots($probeSession, 1)[0] ?? null;

                    if ($nextSlot !== null) {
                        $hoursGap = max(1, ($nextSlot->getTimestamp() - $desiredStart->getTimestamp()) / 3600);
                        $availabilityScore = max(0.2, 1 - min(1, $hoursGap / 72));
                    } else {
                        $availabilityScore = 0.15;
                    }
                }
            }

            $score = round(
                ($workloadScore * 0.25)
                + ($availabilityScore * 0.35)
                + ($ratingScore * 0.25)
                + ($sentimentScore * 0.15),
                3,
            );

            $summaryParts = [];
            if ($availabilityScore >= 0.95) {
                $summaryParts[] = 'available at your selected time';
            } elseif ($nextSlot !== null) {
                $summaryParts[] = 'next opening around ' . $nextSlot->format('D d M H:i');
            } else {
                $summaryParts[] = 'schedule availability should be checked again';
            }

            $summaryParts[] = sprintf('%.1f/5 average rating', $averageRating);
            $summaryParts[] = sprintf('%d active patient%s', $activePatients, $activePatients === 1 ? '' : 's');

            $recommendations[] = [
                'therapist' => $therapist,
                'score' => $score,
                'workload_score' => round($workloadScore, 2),
                'availability_score' => round($availabilityScore, 2),
                'rating_score' => round($ratingScore, 2),
                'sentiment_score' => round($sentimentScore, 2),
                'average_rating' => round($averageRating, 1),
                'active_patients' => $activePatients,
                'summary' => ucfirst(implode(', ', $summaryParts)) . '.',
                'next_slot' => $nextSlot,
            ];
        }

        usort(
            $recommendations,
            static fn (array $left, array $right): int => $right['score'] <=> $left['score'],
        );

        return array_slice($recommendations, 0, $limit);
    }
}
