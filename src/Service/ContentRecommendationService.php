<?php

namespace App\Service;

use App\Entity\Comment;
use App\Entity\Content;

class ContentRecommendationService
{
    public function __construct(private readonly ContentAiService $contentAiService)
    {
    }

    /**
     * @param Content[] $contents
     * @param Comment[] $comments
     * @return Content[]
     */
    public function recommendForUser(int $userId, array $contents, array $comments, ?Content $exclude = null, int $limit = 10): array
    {
        [$profileEmbedding, $interactedIds, $downvotedIds] = $this->buildProfileEmbedding($userId, $contents, $comments);

        if ($profileEmbedding === []) {
            return $this->fallbackRecentContents($contents, $interactedIds, $exclude, $limit);
        }

        $ranked = [];
        foreach ($contents as $content) {
            if ($content->getId() === null) {
                continue;
            }

            if ($exclude instanceof Content && $exclude->getId() === $content->getId()) {
                continue;
            }

            if (isset($interactedIds[$content->getId()])) {
                continue;
            }

            $candidateEmbedding = $content->getEmbedding();
            if ($candidateEmbedding === []) {
                continue;
            }

            $score = $this->contentAiService->cosineSimilarity($profileEmbedding, $candidateEmbedding);
            if (isset($downvotedIds[$content->getId()])) {
                $score -= 0.35;
            }

            $ranked[] = [
                'content' => $content,
                'score' => $score,
                'freshness' => $this->freshnessBonus($content),
            ];
        }

        usort($ranked, static function (array $left, array $right): int {
            $scoreComparison = $right['score'] <=> $left['score'];
            if ($scoreComparison !== 0) {
                return $scoreComparison;
            }

            $freshnessComparison = $right['freshness'] <=> $left['freshness'];
            if ($freshnessComparison !== 0) {
                return $freshnessComparison;
            }

            return ($right['content']->getCreatedAt()?->getTimestamp() ?? 0) <=> ($left['content']->getCreatedAt()?->getTimestamp() ?? 0);
        });

        $recommendations = [];
        $selectedIds = [];
        foreach ($ranked as $item) {
            $content = $item['content'];
            if ($content->getId() === null) {
                continue;
            }

            $recommendations[] = $content;
            $selectedIds[$content->getId()] = true;
        }

        if (count($recommendations) < $limit) {
            foreach ($this->fallbackRecentContents($contents, $interactedIds, $exclude, $limit, $selectedIds) as $content) {
                $recommendations[] = $content;
                $selectedIds[$content->getId() ?? 0] = true;

                if (count($recommendations) >= $limit) {
                    break;
                }
            }
        }

        return array_slice($recommendations, 0, $limit);
    }

    /**
     * @param Content[] $contents
     * @param Comment[] $comments
     * @return array{0:list<float>,1:array<int,true>,2:array<int,true>}
     */
    private function buildProfileEmbedding(int $userId, array $contents, array $comments): array
    {
        $profileEmbedding = [];
        $interactedIds = [];
        $downvotedIds = [];

        foreach ($contents as $content) {
            if ($content->getId() === null) {
                continue;
            }

            $contentId = $content->getId();
            if ($content->hasUpvoteFromUser($userId)) {
                $this->addWeightedEmbedding($profileEmbedding, $content->getEmbedding(), 2.8);
                $interactedIds[$contentId] = true;
            }

            if ($content->hasDownvoteFromUser($userId)) {
                $this->addWeightedEmbedding($profileEmbedding, $content->getEmbedding(), -3.8);
                $interactedIds[$contentId] = true;
                $downvotedIds[$contentId] = true;
            }
        }

        foreach ($comments as $comment) {
            $content = $comment->getContent();
            if (!$content instanceof Content || $content->getId() === null) {
                continue;
            }

            $contentId = $content->getId();
            if ($comment->getUserId() === $userId) {
                $this->addWeightedEmbedding($profileEmbedding, $content->getEmbedding(), 1.9);
                $interactedIds[$contentId] = true;
            }

            if ($comment->hasUpvoteFromUser($userId)) {
                $this->addWeightedEmbedding($profileEmbedding, $content->getEmbedding(), 1.1);
                $interactedIds[$contentId] = true;
            }

            if ($comment->hasDownvoteFromUser($userId)) {
                $this->addWeightedEmbedding($profileEmbedding, $content->getEmbedding(), -1.6);
                $interactedIds[$contentId] = true;
                $downvotedIds[$contentId] = true;
            }
        }

        return [
            $profileEmbedding === [] ? [] : array_values($profileEmbedding),
            $interactedIds,
            $downvotedIds,
        ];
    }

    /**
     * @param Content[] $contents
     * @param array<int, true> $interactedIds
     * @param array<int, true> $selectedIds
     * @return Content[]
     */
    private function fallbackRecentContents(array $contents, array $interactedIds, ?Content $exclude, int $limit, array $selectedIds = []): array
    {
        $recent = [];
        foreach ($contents as $content) {
            if ($content->getId() === null) {
                continue;
            }

            if ($exclude !== null && $exclude->getId() === $content->getId()) {
                continue;
            }

            if (isset($interactedIds[$content->getId()]) || isset($selectedIds[$content->getId()])) {
                continue;
            }

            $recent[] = $content;
        }

        usort($recent, static function (Content $left, Content $right): int {
            $leftTimestamp = $left->getCreatedAt()?->getTimestamp() ?? 0;
            $rightTimestamp = $right->getCreatedAt()?->getTimestamp() ?? 0;

            return $rightTimestamp <=> $leftTimestamp ?: ($right->getId() ?? 0) <=> ($left->getId() ?? 0);
        });

        return array_slice($recent, 0, $limit);
    }

    /**
     * @param array<int, float> $profileEmbedding
     * @param list<float> $embedding
     */
    private function addWeightedEmbedding(array &$profileEmbedding, array $embedding, float $weight): void
    {
        if ($embedding === [] || $weight === 0.0) {
            return;
        }

        foreach ($embedding as $index => $value) {
            $profileEmbedding[$index] = ($profileEmbedding[$index] ?? 0.0) + ((float) $value * $weight);
        }
    }

    private function freshnessBonus(Content $content): float
    {
        $ageSeconds = time() - ($content->getCreatedAt()?->getTimestamp() ?? time());
        $ageDays = max(0.0, $ageSeconds / 86400);

        return max(0.0, 1.5 - min(1.5, $ageDays * 0.04));
    }
}
