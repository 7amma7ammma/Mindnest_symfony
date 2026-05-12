<?php

namespace App\Tests\Service;

use App\Entity\Content;
use App\Service\ContentAiService;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class ContentAiServiceTest extends TestCase
{
    private function createService(): ContentAiService
    {
        $httpClient = $this->createMock(HttpClientInterface::class);

        return new ContentAiService($httpClient);
    }

    private function setPrivateProperty(object $object, string $propertyName, mixed $value): void
    {
        $reflection = new \ReflectionClass($object);

        if (!$reflection->hasProperty($propertyName)) {
            return;
        }

        $property = $reflection->getProperty($propertyName);
        $property->setAccessible(true);
        $property->setValue($object, $value);
    }

    private function setContentId(Content $content, int $id): void
    {
        $this->setPrivateProperty($content, 'id', $id);
    }

    public function testCosineSimilarityReturnsOneForIdenticalVectors(): void
    {
        $service = $this->createService();

        $result = $service->cosineSimilarity([1, 2, 3], [1, 2, 3]);

        $this->assertEqualsWithDelta(1.0, $result, 0.0001);
    }

    public function testCosineSimilarityReturnsZeroWhenOneVectorIsEmptyOrZero(): void
    {
        $service = $this->createService();

        $result = $service->cosineSimilarity([0, 0, 0], [1, 2, 3]);

        $this->assertSame(0.0, $result);
    }

    public function testFindNearDuplicateReturnsNullWhenSubjectHasNoEmbedding(): void
    {
        $service = $this->createService();

        $subject = new Content();
        $this->setContentId($subject, 1);
        $subject->setEmbedding([]);

        $candidate = new Content();
        $this->setContentId($candidate, 2);
        $candidate->setEmbedding([1, 0, 0]);

        $result = $service->findNearDuplicate($subject, [$candidate]);

        $this->assertNull($result);
    }

    public function testFindNearDuplicateFindsMostSimilarContent(): void
    {
        $service = $this->createService();

        $subject = new Content();
        $this->setContentId($subject, 1);
        $subject->setEmbedding([1, 0, 0]);

        $candidateLow = new Content();
        $this->setContentId($candidateLow, 2);
        $candidateLow->setEmbedding([0, 1, 0]);

        $candidateHigh = new Content();
        $this->setContentId($candidateHigh, 3);
        $candidateHigh->setEmbedding([0.99, 0.01, 0]);

        $result = $service->findNearDuplicate($subject, [$candidateLow, $candidateHigh], 0.90);

        $this->assertNotNull($result);
        $this->assertSame($candidateHigh, $result['content']);
        $this->assertGreaterThanOrEqual(0.90, $result['similarity']);
    }

    public function testFindNearDuplicateReturnsNullWhenSimilarityIsBelowMinimum(): void
    {
        $service = $this->createService();

        $subject = new Content();
        $this->setContentId($subject, 1);
        $subject->setEmbedding([1, 0, 0]);

        $candidate = new Content();
        $this->setContentId($candidate, 2);
        $candidate->setEmbedding([0, 1, 0]);

        $result = $service->findNearDuplicate($subject, [$candidate], 0.90);

        $this->assertNull($result);
    }

    public function testRefreshContentInsightsUsesFallbackWhenRemoteIsDisabled(): void
    {
        $service = $this->createService();

        $content = new Content();
        $this->setContentId($content, 1);

        $content
            ->setTitle('Managing stress')
            ->setType('Article')
            ->setCategory('Wellbeing')
            ->setDescription('Simple breathing exercises can help users slow down. Short routines are easier to repeat.')
            ->setSourceUrl('https://example.com/stress')
            ->setEmbedding([1, 2, 3]);

        $service->refreshContentInsights($content, false);

        $this->assertNotEmpty($content->getAiSummary());
        $this->assertNotEmpty($content->getAiTakeaways());
        $this->assertCount(3, $content->getAiTakeaways());

        // assertEquals accepts 1 and 1.0 as equal numeric values.
        $this->assertEquals([1, 2, 3], $content->getEmbedding());

        $this->assertInstanceOf(\DateTimeImmutable::class, $content->getAiSummaryUpdatedAt());
    }

    public function testEnsureContentInsightsReturnsFalseWhenInsightsAlreadyExist(): void
    {
        $service = $this->createService();

        $content = new Content();
        $this->setContentId($content, 1);

        $content
            ->setAiSummary('Already generated summary.')
            ->setAiTakeaways([
                'First takeaway',
                'Second takeaway',
                'Third takeaway',
            ]);

        $result = $service->ensureContentInsights($content, false);

        $this->assertFalse($result);
    }

    public function testEnsureContentInsightsReturnsTrueAndGeneratesFallbackWhenMissing(): void
    {
        $service = $this->createService();

        $content = new Content();
        $this->setContentId($content, 1);

        $content
            ->setTitle('Sleep routine')
            ->setType('Article')
            ->setCategory('Habits')
            ->setDescription('A calm evening routine can make sleep easier.');

        $result = $service->ensureContentInsights($content, false);

        $this->assertTrue($result);
        $this->assertNotEmpty($content->getAiSummary());
        $this->assertNotEmpty($content->getAiTakeaways());
        $this->assertInstanceOf(\DateTimeImmutable::class, $content->getAiSummaryUpdatedAt());
    }

    public function testFindRelatedContentsReturnsBestCandidatesByScore(): void
    {
        $service = $this->createService();

        $target = new Content();
        $this->setContentId($target, 1);

        $target
            ->setTitle('Breathing for stress')
            ->setDescription('Breathing exercises for stress relief')
            ->setCategory('Stress')
            ->setType('Article')
            ->setEmbedding([1, 0, 0]);

        $related = new Content();
        $this->setContentId($related, 2);

        $related
            ->setTitle('Stress breathing guide')
            ->setDescription('Breathing exercises to manage stress')
            ->setCategory('Stress')
            ->setType('Article')
            ->setEmbedding([0.99, 0.01, 0]);

        $this->setPrivateProperty($related, 'score', 10);
        $this->setPrivateProperty($related, 'upvotes', 20);
        $this->setPrivateProperty($related, 'createdAt', new \DateTimeImmutable());

        $lessRelated = new Content();
        $this->setContentId($lessRelated, 3);

        $lessRelated
            ->setTitle('Cooking ideas')
            ->setDescription('Easy meal preparation ideas')
            ->setCategory('Food')
            ->setType('Video')
            ->setEmbedding([0, 1, 0]);

        $this->setPrivateProperty($lessRelated, 'score', 0);
        $this->setPrivateProperty($lessRelated, 'upvotes', 0);
        $this->setPrivateProperty($lessRelated, 'createdAt', new \DateTimeImmutable('-30 days'));

        $result = $service->findRelatedContents($target, [$lessRelated, $related], 1);

        $this->assertCount(1, $result);
        $this->assertSame($related, $result[0]);
    }
}