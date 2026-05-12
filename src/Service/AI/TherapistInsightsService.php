<?php

namespace App\Service\AI;

use App\Entity\TherapySession;
use App\Entity\User;
use App\Repository\SessionFeedbackRepository;
use App\Repository\TherapySessionRepository;

class TherapistInsightsService
{
    public function __construct(
        private readonly TherapySessionRepository $sessionRepository,
        private readonly SessionFeedbackRepository $feedbackRepository,
        private readonly FeedbackInsightService $feedbackInsightService,
    ) {}

    /**
     * @return array{
     *     headline: string,
     *     items: string[],
     *     follow_up_gap_count: int,
     *     cancellation_rate: float,
     *     average_rating: ?float
     * }
     */
    public function buildInsights(User $therapist): array
    {
        $sessions = $this->sessionRepository->findByTherapist($therapist->getId() ?? 0);
        $feedbacks = $this->feedbackRepository->findForTherapist($therapist->getId() ?? 0);

        if ($sessions === []) {
            return [
                'headline' => 'No therapist insight is available yet.',
                'items' => ['Complete a few sessions and collect feedback to unlock performance insights.'],
                'follow_up_gap_count' => 0,
                'cancellation_rate' => 0.0,
                'average_rating' => null,
            ];
        }

        $now = new \DateTimeImmutable('now');
        $monthStart = $now->modify('first day of this month 00:00:00');
        $previousMonthStart = $monthStart->modify('-1 month');

        $currentMonth = array_filter(
            $sessions,
            static fn (TherapySession $session): bool => ($session->getSessionDate() ?? $now) >= $monthStart,
        );
        $previousMonth = array_filter(
            $sessions,
            static fn (TherapySession $session): bool => ($session->getSessionDate() ?? $now) >= $previousMonthStart
                && ($session->getSessionDate() ?? $now) < $monthStart,
        );

        $currentCancellationRate = $this->calculateCancellationRate($currentMonth);
        $previousCancellationRate = $this->calculateCancellationRate($previousMonth);

        $items = [];
        if ($previousMonth !== [] && $currentMonth !== []) {
            $delta = round(($currentCancellationRate - $previousCancellationRate) * 100);
            if ($delta > 0) {
                $items[] = sprintf('Your cancellation rate increased by %d%% compared with last month.', $delta);
            } elseif ($delta < 0) {
                $items[] = sprintf('Your cancellation rate dropped by %d%% compared with last month.', abs($delta));
            }
        }

        $averageRating = $this->feedbackRepository->getAverageRatingForTherapist($therapist->getId() ?? 0);
        if ($averageRating !== null) {
            $items[] = sprintf('Patients currently rate you %.1f/5 on average across submitted feedback.', $averageRating);
        }

        $topicScores = [];
        $complaintScores = [];
        foreach ($feedbacks as $feedback) {
            $analysis = $this->feedbackInsightService->analyzeComment($feedback->getComment());
            foreach ($analysis['topics'] as $topic) {
                $topicScores[$topic] = ($topicScores[$topic] ?? 0) + 1;
            }
            foreach ($analysis['complaints'] as $complaint) {
                $complaintScores[$complaint] = ($complaintScores[$complaint] ?? 0) + 1;
            }
        }

        arsort($topicScores);
        arsort($complaintScores);

        if ($topicScores !== []) {
            $topTopic = (string) array_key_first($topicScores);
            $items[] = sprintf('Patients most often mention %s in their written feedback.', str_replace('_', ' ', $topTopic));
        }

        if ($complaintScores !== []) {
            $topComplaint = (string) array_key_first($complaintScores);
            $items[] = sprintf('Recent written feedback repeatedly references %s as an area to improve.', str_replace('_', ' ', $topComplaint));
        }

        $followUpGapCount = $this->countPatientsWithoutFollowUp($sessions, $now);
        if ($followUpGapCount > 0) {
            $items[] = sprintf('You have %d patient%s without a future follow-up session booked.', $followUpGapCount, $followUpGapCount === 1 ? '' : 's');
        }

        if ($items === []) {
            $items[] = 'Your session record looks stable right now, with no strong risk trend detected.';
        }

        return [
            'headline' => 'AI-style therapist performance insights',
            'items' => array_slice($items, 0, 4),
            'follow_up_gap_count' => $followUpGapCount,
            'cancellation_rate' => round($currentCancellationRate * 100, 1),
            'average_rating' => $averageRating,
        ];
    }

    /**
     * @param TherapySession[] $sessions
     */
    private function calculateCancellationRate(array $sessions): float
    {
        if ($sessions === []) {
            return 0.0;
        }

        $cancelled = count(array_filter(
            $sessions,
            static fn (TherapySession $session): bool => $session->getSessionStatus() === 'Cancelled'
                || $session->getSessionStatus() === 'Missed',
        ));

        return $cancelled / count($sessions);
    }

    /**
     * @param TherapySession[] $sessions
     */
    private function countPatientsWithoutFollowUp(array $sessions, \DateTimeImmutable $now): int
    {
        $completedPatientIds = [];
        $futurePatientIds = [];

        foreach ($sessions as $session) {
            $patientId = $session->getPatient()?->getId();
            if ($patientId === null) {
                continue;
            }

            if ($session->getSessionStatus() === 'Completed') {
                $completedPatientIds[$patientId] = true;
            }

            if (
                $session->getSessionStatus() === 'Scheduled'
                && $session->getSessionDate() !== null
                && $session->getSessionDate() > $now
            ) {
                $futurePatientIds[$patientId] = true;
            }
        }

        return count(array_diff_key($completedPatientIds, $futurePatientIds));
    }
}
