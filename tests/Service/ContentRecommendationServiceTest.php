<?php

namespace App\Tests\Service;

use App\Entity\Comment;
use App\Entity\Content;
use App\Service\ContentRecommendationService;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class ContentRecommendationServiceTest extends KernelTestCase
{
    public function testRecommendationsPreferSemanticallySimilarContent(): void
    {
        self::bootKernel();

        /** @var ContentRecommendationService $service */
        $service = static::getContainer()->get(ContentRecommendationService::class);

        $downvotedContent = $this->createContent(1, [1.0, 0.0, 0.0], 'Tense topic');
        $targetContent = $this->createContent(2, [0.0, 1.0, 0.0], 'Calm topic');
        $closestCandidate = $this->createContent(3, [0.05, 0.95, 0.0], 'Calm follow-up');
        $weakerCandidate = $this->createContent(4, [0.95, 0.05, 0.0], 'Tense follow-up');

        $downvotedContent->setDownvotersJson('["user:7"]');

        $comment = new Comment();
        $comment->setContent($targetContent);
        $comment->setUserId(7);
        $comment->setText('Helpful perspective');
        $comment->setCreatedAt(new \DateTimeImmutable('-2 hours'));
        $comment->setUpvotes(0);
        $comment->setUpvotersJson('[]');
        $comment->setDownvotersJson('[]');

        $recommendations = $service->recommendForUser(
            7,
            [$downvotedContent, $targetContent, $closestCandidate, $weakerCandidate],
            [$comment],
            null,
            2,
        );

        self::assertCount(2, $recommendations);
        self::assertSame(3, $recommendations[0]->getId());
        self::assertSame(4, $recommendations[1]->getId());
    }

    private function createContent(int $id, array $embedding, string $title): Content
    {
        $content = new Content();
        $content->setTitle($title);
        $content->setDescription('Short description for ' . $title);
        $content->setType('Article');
        $content->setCategory('Wellbeing');
        $content->setCreatedAt(new \DateTimeImmutable('-1 day'));
        $content->setUpvotes(0);
        $content->setDownvotes(0);
        $content->setUpvotersJson('[]');
        $content->setDownvotersJson('[]');
        $content->setEmbedding($embedding);

        $this->setId($content, $id);

        return $content;
    }

    private function setId(object $entity, int $id): void
    {
        $reflectionProperty = new \ReflectionProperty($entity, 'id');
        $reflectionProperty->setAccessible(true);
        $reflectionProperty->setValue($entity, $id);
    }
}