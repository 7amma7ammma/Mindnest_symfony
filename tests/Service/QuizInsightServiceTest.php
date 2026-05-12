<?php

namespace App\Tests\Service;

use App\Entity\Journal;
use App\Entity\Quiz;
use App\Entity\QuizResult;
use App\Repository\JournalRepository;
use App\Service\QuizInsightService;
use Doctrine\Common\Collections\ArrayCollection;
use PHPUnit\Framework\TestCase;

class QuizInsightServiceTest extends TestCase
{
    public function testRecommendForMoodUsesQuizCategoriesAndMoodKeywords(): void
    {
        $journalRepository = $this->createMock(JournalRepository::class);
        $service = new QuizInsightService($journalRepository);

        $mentalQuiz = (new Quiz())
            ->setTitle('Mental reset')
            ->setCategory('Mental wellness');
        $this->setPrivateProperty($mentalQuiz, 'id', 10);

        $stressQuiz = (new Quiz())
            ->setTitle('Stress coping guide')
            ->setCategory('General');
        $this->setPrivateProperty($stressQuiz, 'id', 11);

        $recommendations = $service->recommendForMood(
            'negative',
            ['stress'],
            [$mentalQuiz, $stressQuiz]
        );

        $this->assertCount(2, $recommendations);
        $this->assertSame(10, $recommendations[0]['id']);
        $this->assertSame('Mental wellness', $recommendations[0]['category']);
        $this->assertStringContainsString('mental', strtolower($recommendations[0]['reason']));
        $this->assertSame(11, $recommendations[1]['id']);
        $this->assertStringContainsString('stress', strtolower($recommendations[1]['reason']));
    }

    public function testSummarizeQuizResultsReturnsCommunitySummaryAndLatestAttempts(): void
    {
        $journal = (new Journal())
            ->setTitle('Anxiety after work')
            ->setContent('I felt anxiety after work and therapy helped me feel better.')
            ->setMood('positive')
            ->setDate(new \DateTimeImmutable('-2 days'));

        $journalRepository = $this->createMock(JournalRepository::class);
        $journalRepository
            ->method('findAll')
            ->willReturn([$journal]);

        $service = new QuizInsightService($journalRepository);

        $quiz = (new Quiz())
            ->setTitle('Anxiety check-in')
            ->setCategory('anxiety');

        $firstResult = (new QuizResult())
            ->setPlayerName('Alice')
            ->setScore(8)
            ->setTotalQuestions(10)
            ->setCompletedAt(new \DateTimeImmutable('2026-05-01 10:00:00'));

        $secondResult = (new QuizResult())
            ->setPlayerName('Bob')
            ->setScore(7)
            ->setTotalQuestions(10)
            ->setCompletedAt(new \DateTimeImmutable('2026-05-01 09:00:00'));

        $this->setPrivateProperty($quiz, 'results', new ArrayCollection([$firstResult, $secondResult]));

        $summary = $service->summarizeQuizResults($quiz);

        $this->assertSame(2, $summary['totalAttempts']);
        $this->assertNull($summary['averagePercent']);
        $this->assertSame('2 participants engaged', $summary['recentTrend']);
        $this->assertSame('2 total quiz completion(s) from 2 unique participant(s)', $summary['scoreBandSummary']);
        $this->assertStringContainsString('discussion with 1 journal entries', $summary['therapistSummary']);
        $this->assertCount(2, $summary['latestAttempts']);
        $this->assertSame('Alice', $summary['latestAttempts'][0]['name']);
        $this->assertSame(80.0, $summary['latestAttempts'][0]['percent']);
    }

    public function testSummarizeQuizResultsReturnsEmptyStateWhenNoAttemptsExist(): void
    {
        $journalRepository = $this->createMock(JournalRepository::class);
        $service = new QuizInsightService($journalRepository);

        $summary = $service->summarizeQuizResults(new Quiz());

        $this->assertSame(0, $summary['totalAttempts']);
        $this->assertNull($summary['averagePercent']);
        $this->assertSame('No participants yet.', $summary['recentTrend']);
        $this->assertSame('No forum activity.', $summary['scoreBandSummary']);
        $this->assertSame([], $summary['latestAttempts']);
    }

    private function setPrivateProperty(object $object, string $propertyName, mixed $value): void
    {
        $reflection = new \ReflectionClass($object);
        $property = $reflection->getProperty($propertyName);
        $property->setAccessible(true);
        $property->setValue($object, $value);
    }
}
