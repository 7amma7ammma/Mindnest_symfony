<?php

namespace App\Tests\Service;

use App\Service\AIJournalAnalysisService;
use App\Service\MoodAnalyzerService;
use App\Service\SentimentAnalysisService;
use PHPUnit\Framework\TestCase;

class MoodAnalyzerServiceTest extends TestCase
{
    public function testAnalyzeMoodDataCombinesAiAndSentimentSignals(): void
    {
        $sentiment = $this->createMock(SentimentAnalysisService::class);
        $sentiment
            ->method('analyse')
            ->with('I feel happy and grateful today.')
            ->willReturn([
                'sentiment' => 'Positive',
                'score' => 0.6,
            ]);

        $ai = $this->createMock(AIJournalAnalysisService::class);
        $ai
            ->method('analyzeMood')
            ->with('Daily note', 'I feel happy and grateful today.')
            ->willReturn([
                'success' => true,
                'provider' => 'anthropic',
                'analysis' => [
                    'primaryMood' => 'Hopeful',
                    'moodIntensity' => 7,
                    'emotionalTones' => ['optimistic', 'grateful'],
                    'triggers' => ['supportive routine'],
                    'patterns' => ['steady progress'],
                    'positiveFocuses' => ['gratitude'],
                    'insights' => 'You are noticing steady improvement.',
                    'suggestedReflection' => 'What helped today?',
                    'wellnessRecommendation' => 'Keep journaling.',
                    'isUrgent' => false,
                ],
            ]);

        $service = new MoodAnalyzerService($sentiment, $ai);

        $result = $service->analyzeMoodData('I feel happy and grateful today.', 'Daily note');

        $this->assertSame('Hopeful', $result['mood']);
        $this->assertSame(8.9, $result['happiness']);
        $this->assertContains('Joy (1)', $result['emotions']);
        $this->assertContains('Gratitude (1)', $result['emotions']);
        $this->assertSame('Anthropic Claude', $result['apiUsed']);
        $this->assertSame(['supportive routine'], $result['triggers']);
        $this->assertSame('Keep journaling.', $result['recommendation']);
        $this->assertStringContainsString('AI MOOD ANALYSIS REPORT', $result['report']);
    }

    public function testAnalyzeMoodDataFallsBackWhenSentimentServiceThrows(): void
    {
        $sentiment = $this->createMock(SentimentAnalysisService::class);
        $sentiment
            ->method('analyse')
            ->willThrowException(new \RuntimeException('Sentiment unavailable'));

        $ai = $this->createMock(AIJournalAnalysisService::class);
        $ai
            ->method('analyzeMood')
            ->willReturn([
                'success' => false,
                'provider' => 'fallback',
                'analysis' => [
                    'primaryMood' => 'Neutral',
                    'moodIntensity' => 4,
                    'emotionalTones' => [],
                    'triggers' => [],
                    'patterns' => [],
                    'positiveFocuses' => [],
                    'insights' => 'No strong pattern detected.',
                    'suggestedReflection' => 'Notice one small detail.',
                    'wellnessRecommendation' => 'Take a quiet pause.',
                    'isUrgent' => false,
                ],
            ]);

        $service = new MoodAnalyzerService($sentiment, $ai);

        $result = $service->analyzeMoodData('Plain text');

        $this->assertSame('Neutral', $result['mood']);
        $this->assertSame(5.0, $result['happiness']);
        $this->assertSame('Local fallback analysis', $result['apiUsed']);
        $this->assertSame('Neutral', $result['sentiment']['sentiment']);
    }
}
