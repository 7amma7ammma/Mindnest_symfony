<?php

namespace App\Tests\Service\AI;

use App\Service\AI\FeedbackInsightService;
use PHPUnit\Framework\TestCase;

class FeedbackInsightServiceTest extends TestCase
{
    public function testAnalyzeCommentExtractsTopicsEmotionsAndComplaints(): void
    {
        $service = new FeedbackInsightService();

        $result = $service->analyzeComment('I felt heard and safe, but the therapist seemed rushed and unclear about the next session plan.');

        $this->assertStringContainsString('communication, support, follow_up', $result['summary']);
        $this->assertSame(['communication', 'support', 'follow_up'], $result['topics']);
        $this->assertSame(['relieved', 'frustrated'], $result['emotions']);
        $this->assertSame(['rushed', 'unclear'], $result['complaints']);
    }

    public function testAnalyzeCommentHandlesEmptyFeedback(): void
    {
        $service = new FeedbackInsightService();

        $result = $service->analyzeComment('   ');

        $this->assertSame('No written feedback was provided.', $result['summary']);
        $this->assertSame([], $result['topics']);
        $this->assertSame([], $result['emotions']);
        $this->assertSame([], $result['complaints']);
    }
}
