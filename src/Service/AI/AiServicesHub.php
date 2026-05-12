<?php

namespace App\Service\AI;

use App\Entity\TherapySession;
use App\Entity\User;
use App\Service\SentimentAnalysisService;

class AiServicesHub
{
    public function __construct(
        private readonly SentimentAnalysisService $sentimentAnalysisService,
        private readonly PredictionService $predictionService,
        private readonly TherapistMatchingService $therapistMatchingService,
        private readonly FeedbackInsightService $feedbackInsightService,
        private readonly TherapistInsightsService $therapistInsightsService,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function analyseSentiment(string $text): array
    {
        return $this->sentimentAnalysisService->analyse($text);
    }

    public function predictNoShow(User $user, TherapySession $session): float
    {
        return $this->predictionService->predictNoShow($user, $session);
    }

    /**
     * @return array<int, array{
     *     therapist: \App\Entity\User,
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
    public function recommendTherapists(
        User $patient,
        ?\DateTimeInterface $desiredStart = null,
        ?int $durationMinutes = null,
        int $limit = 3,
    ): array {
        return $this->therapistMatchingService->recommendForBooking($patient, $desiredStart, $durationMinutes, $limit);
    }

    /**
     * @return array<string, mixed>
     */
    public function analyseFeedbackText(?string $comment): array
    {
        return $this->feedbackInsightService->analyzeComment($comment);
    }

    /**
     * @return array<string, mixed>
     */
    public function buildTherapistInsights(User $therapist): array
    {
        return $this->therapistInsightsService->buildInsights($therapist);
    }
}
