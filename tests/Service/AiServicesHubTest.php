<?php

namespace App\Tests\Service;

use App\Entity\TherapySession;
use App\Entity\User;
use App\Service\AI\AiServicesHub;
use App\Service\AI\FeedbackInsightService;
use App\Service\AI\PredictionService;
use App\Service\AI\TherapistInsightsService;
use App\Service\AI\TherapistMatchingService;
use App\Service\SentimentAnalysisService;
use PHPUnit\Framework\TestCase;

class AiServicesHubTest extends TestCase
{
    public function testHubDelegatesToItsUnderlyingServices(): void
    {
        $sentimentService = $this->createMock(SentimentAnalysisService::class);
        $predictionService = $this->createMock(PredictionService::class);
        $matchingService = $this->createMock(TherapistMatchingService::class);
        $feedbackInsightService = $this->createMock(FeedbackInsightService::class);
        $therapistInsightsService = $this->createMock(TherapistInsightsService::class);

        $patient = new User();
        $therapist = new User();
        $session = new TherapySession();

        $desiredStart = new \DateTimeImmutable('2026-05-08 10:00:00');
        $sentimentPayload = ['sentiment' => 'positive'];
        $matchingPayload = [[
            'therapist' => $therapist,
            'score' => 0.95,
            'workload_score' => 0.8,
            'availability_score' => 1.0,
            'rating_score' => 0.9,
            'sentiment_score' => 0.85,
            'average_rating' => 4.8,
            'active_patients' => 3,
            'nearest_free_slot' => '2026-05-09 10:00',
            'available_at' => '2026-05-09 10:00',
        ]];
        $feedbackPayload = ['summary' => 'Looks good'];
        $insightsPayload = ['sessions' => 12];

        $sentimentService
            ->expects($this->once())
            ->method('analyse')
            ->with('calm message')
            ->willReturn($sentimentPayload);

        $predictionService
            ->expects($this->once())
            ->method('predictNoShow')
            ->with($patient, $session)
            ->willReturn(0.42);

        $matchingService
            ->expects($this->once())
            ->method('recommendForBooking')
            ->with($patient, $desiredStart, 60, 2)
            ->willReturn($matchingPayload);

        $feedbackInsightService
            ->expects($this->once())
            ->method('analyzeComment')
            ->with('Helpful feedback')
            ->willReturn($feedbackPayload);

        $therapistInsightsService
            ->expects($this->once())
            ->method('buildInsights')
            ->with($therapist)
            ->willReturn($insightsPayload);

        $hub = new AiServicesHub(
            $sentimentService,
            $predictionService,
            $matchingService,
            $feedbackInsightService,
            $therapistInsightsService
        );

        $this->assertSame($sentimentPayload, $hub->analyseSentiment('calm message'));
        $this->assertSame(0.42, $hub->predictNoShow($patient, $session));
        $this->assertSame($matchingPayload, $hub->recommendTherapists($patient, $desiredStart, 60, 2));
        $this->assertSame($feedbackPayload, $hub->analyseFeedbackText('Helpful feedback'));
        $this->assertSame($insightsPayload, $hub->buildTherapistInsights($therapist));
    }
}
