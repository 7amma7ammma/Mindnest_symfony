<?php

namespace App\Service\AI;

use App\Entity\TherapySession;
use App\Entity\User;
use App\Repository\SessionFeedbackRepository;
use App\Repository\TherapySessionRepository;

class PredictionService
{
    public function __construct(
        private readonly TherapySessionRepository $sessionRepository,
        private readonly SessionFeedbackRepository $feedbackRepository,
    ) {}

    public function predictNoShow(User $user, TherapySession $session): float
    {
        $history = $this->sessionRepository->findBy(
            ['patient' => $user],
            ['sessionDate' => 'DESC'],
            20,
        );

        $completed = 0;
        $cancelled = 0;
        $missed = 0;

        foreach ($history as $pastSession) {
            $status = $pastSession->getSessionStatus();
            if ($status === 'Completed') {
                ++$completed;
            } elseif ($status === 'Cancelled') {
                ++$cancelled;
            } elseif ($status === 'Missed') {
                ++$missed;
            }
        }

        $historyCount = max(1, count($history));
        $historyRisk = (($cancelled * 0.55) + ($missed * 0.85)) / $historyCount;

        $shortNoticeRisk = 0.0;
        if ($session->getSessionDate() !== null) {
            $hoursUntilSession = (
                $session->getSessionDate()->getTimestamp() - (new \DateTimeImmutable())->getTimestamp()
            ) / 3600;

            if ($hoursUntilSession < 6) {
                $shortNoticeRisk = 0.28;
            } elseif ($hoursUntilSession < 24) {
                $shortNoticeRisk = 0.14;
            }
        }

        $averageRating = $this->feedbackRepository->getAverageRatingForPatient($user->getId() ?? 0);
        $engagementBoost = $averageRating !== null
            ? max(0.0, (3.5 - $averageRating) / 10)
            : 0.04;

        $stabilityBoost = $completed >= 3 ? -0.12 : 0.0;

        $score = 0.16 + $historyRisk + $shortNoticeRisk + $engagementBoost + $stabilityBoost;

        return max(0.02, min(0.98, round($score, 2)));
    }
}
