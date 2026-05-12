<?php

namespace App\Service;

use App\Entity\Content;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class ContentAiService
{
    public function __construct(private readonly HttpClientInterface $httpClient)
    {
    }

    /**
     * @param Content[] $contents
     * @return array{content:Content, similarity:float}|null
     */
    public function findNearDuplicate(Content $subject, array $contents, float $minimumSimilarity = 0.93): ?array
    {
        $subjectEmbedding = $subject->getEmbedding();
        if ($subjectEmbedding === []) {
            return null;
        }

        $bestCandidate = null;
        $bestSimilarity = 0.0;

        foreach ($contents as $candidate) {
            if ($subject->getId() !== null && $candidate->getId() !== null && $subject->getId() === $candidate->getId()) {
                continue;
            }

            $candidateEmbedding = $candidate->getEmbedding();
            if ($candidateEmbedding === []) {
                continue;
            }

            $similarity = $this->cosineSimilarity($subjectEmbedding, $candidateEmbedding);
            if ($similarity <= $bestSimilarity) {
                continue;
            }

            $bestCandidate = $candidate;
            $bestSimilarity = $similarity;
        }

        if (!$bestCandidate instanceof Content || $bestSimilarity < $minimumSimilarity) {
            return null;
        }

        return [
            'content' => $bestCandidate,
            'similarity' => round($bestSimilarity, 4),
        ];
    }

    public function refreshContentInsights(Content $content, bool $allowRemote = true): void
    {
        $fallback = $this->buildFallbackInsight($content);
        $summary = $fallback['summary'];
        $takeaways = $fallback['takeaways'];
        $embedding = $content->getEmbedding();

        $openAiKey = $this->readEnv('OPENAI_API_KEY');
        if ($allowRemote && $openAiKey !== '') {
            try {
                $generated = $this->generateSummaryWithOpenAi($content, $openAiKey);
                $summary = $generated['summary'];
                $takeaways = $generated['takeaways'];
            } catch (\Throwable) {
                // Keep the deterministic fallback summary if the API call fails.
            }

            try {
                $embedding = $this->generateEmbeddingWithOpenAi(
                    $this->buildEmbeddingText($content, $summary, $takeaways),
                    $openAiKey,
                );
            } catch (\Throwable) {
                // Keep any previously stored embedding when refresh fails.
            }
        }

        $content
            ->setAiSummary($summary)
            ->setAiTakeaways($takeaways)
            ->setEmbedding($embedding)
            ->setAiSummaryUpdatedAt(new \DateTimeImmutable());
    }

    public function ensureContentInsights(Content $content, bool $allowRemote = true): bool
    {
        if (
            trim((string) $content->getAiSummary()) !== ''
            && $content->getAiTakeaways() !== []
        ) {
            return false;
        }

        $this->refreshContentInsights($content, $allowRemote);

        return true;
    }

    /**
     * @param Content[] $contents
     * @return Content[]
     */
    public function findRelatedContents(Content $target, array $contents, int $limit = 3): array
    {
        $targetEmbedding = $target->getEmbedding();
        $ranked = [];

        foreach ($contents as $candidate) {
            if ($candidate->getId() === null) {
                continue;
            }

            if ($candidate->getId() === $target->getId()) {
                continue;
            }

            $ranked[] = [
                'content' => $candidate,
                'score' => $this->scoreRelatedContent($target, $candidate, $targetEmbedding),
            ];
        }

        usort($ranked, static fn (array $left, array $right): int => $right['score'] <=> $left['score']);

        return array_slice(array_map(static fn (array $item): Content => $item['content'], $ranked), 0, $limit);
    }

    /**
     * @return array{summary:string, takeaways:list<string>}
     */
    private function generateSummaryWithOpenAi(Content $content, string $apiKey): array
    {
        $response = $this->httpClient->request('POST', 'https://api.openai.com/v1/chat/completions', [
            'headers' => [
                'Authorization' => 'Bearer ' . $apiKey,
                'Content-Type' => 'application/json',
            ],
            'timeout' => $this->readFloatEnv('OPENAI_CONTENT_TIMEOUT', 6.0),
            'max_duration' => $this->readFloatEnv('OPENAI_CONTENT_TIMEOUT', 6.0),
            'json' => [
                'model' => $this->readEnv('OPENAI_CONTENT_SUMMARY_MODEL', 'gpt-4o-mini'),
                'response_format' => ['type' => 'json_object'],
                'messages' => [
                    [
                        'role' => 'system',
                        'content' => 'You enrich a mental wellness content catalog. Return compact JSON with keys summary and takeaways. summary must be 1-2 grounded sentences, max 220 characters. takeaways must be an array of exactly 3 short strings, each max 90 characters. Avoid medical claims, avoid mentioning AI, and stay faithful to the source.',
                    ],
                    [
                        'role' => 'user',
                        'content' => $this->buildSummaryPrompt($content),
                    ],
                ],
                'temperature' => 0.25,
            ],
        ]);

        $payload = $response->toArray(false);
        $contentString = (string) ($payload['choices'][0]['message']['content'] ?? '');
        $decoded = json_decode($contentString, true);
        if (!is_array($decoded)) {
            throw new \RuntimeException('Invalid summary payload.');
        }

        $summary = $this->normalizeSummary($decoded['summary'] ?? null);
        $takeaways = $this->normalizeTakeaways($decoded['takeaways'] ?? null);
        if ($summary === '' || $takeaways === []) {
            throw new \RuntimeException('Summary payload missing usable content.');
        }

        return [
            'summary' => $summary,
            'takeaways' => $takeaways,
        ];
    }

    /**
     * @return list<float>
     */
    private function generateEmbeddingWithOpenAi(string $text, string $apiKey): array
    {
        if (trim($text) === '') {
            return [];
        }

        $response = $this->httpClient->request('POST', 'https://api.openai.com/v1/embeddings', [
            'headers' => [
                'Authorization' => 'Bearer ' . $apiKey,
                'Content-Type' => 'application/json',
            ],
            'timeout' => $this->readFloatEnv('OPENAI_CONTENT_TIMEOUT', 6.0),
            'max_duration' => $this->readFloatEnv('OPENAI_CONTENT_TIMEOUT', 6.0),
            'json' => [
                'model' => $this->readEnv('OPENAI_CONTENT_EMBEDDING_MODEL', 'text-embedding-3-small'),
                'input' => mb_substr($text, 0, 6000),
                'encoding_format' => 'float',
            ],
        ]);

        $payload = $response->toArray(false);
        $embedding = $payload['data'][0]['embedding'] ?? null;
        if (!is_array($embedding)) {
            throw new \RuntimeException('Invalid embedding payload.');
        }

        $normalized = [];
        foreach ($embedding as $value) {
            if (is_numeric($value)) {
                $normalized[] = (float) $value;
            }
        }

        if ($normalized === []) {
            throw new \RuntimeException('Embedding payload was empty.');
        }

        return $normalized;
    }

    /**
     * @return array{summary:string, takeaways:list<string>}
     */
    private function buildFallbackInsight(Content $content): array
    {
        $description = trim((string) $content->getDescription());
        $title = trim((string) $content->getTitle());
        $category = trim((string) $content->getCategory());
        $type = trim((string) $content->getType());

        $summarySource = $description !== '' ? $description : ($title !== '' ? $title : 'MindNest content');
        $summary = mb_substr($summarySource, 0, 220);
        if ($description !== '' && !str_ends_with($summary, '.') && mb_strlen($description) <= 220) {
            $summary .= '.';
        }

        if (trim($summary) === '') {
            $summary = sprintf(
                'A %s item designed to support %s with grounded, accessible guidance.',
                $type !== '' ? strtolower($type) : 'content',
                $category !== '' ? strtolower($category) : 'everyday wellbeing',
            );
        }

        $takeaways = [];
        foreach ($this->splitIntoSentences($description !== '' ? $description : $title) as $sentence) {
            $takeaways[] = $sentence;
            if (count($takeaways) >= 3) {
                break;
            }
        }

        if ($category !== '') {
            $takeaways[] = 'Focus area: ' . $category;
        }

        if ($type !== '') {
            $takeaways[] = 'Format: ' . $type;
        }

        if (trim((string) $content->getSourceUrl()) !== '') {
            $takeaways[] = 'Includes a source link for the full material';
        }

        $takeaways = $this->normalizeTakeaways($takeaways);
        if ($takeaways === []) {
            $takeaways = [
                'Built to be easy to revisit later',
                'Grounded in the original source details',
                'Fits within the current wellness content feed',
            ];
        }

        return [
            'summary' => $this->normalizeSummary($summary),
            'takeaways' => $takeaways,
        ];
    }

    private function buildSummaryPrompt(Content $content): string
    {
        return implode("\n", [
            'Title: ' . trim((string) $content->getTitle()),
            'Type: ' . trim((string) $content->getType()),
            'Category: ' . trim((string) $content->getCategory()),
            'Description: ' . trim((string) $content->getDescription()),
            'Source URL: ' . trim((string) $content->getSourceUrl()),
        ]);
    }

    /**
     * @param list<string> $takeaways
     */
    private function buildEmbeddingText(Content $content, string $summary, array $takeaways): string
    {
        return implode("\n", array_filter([
            trim((string) $content->getTitle()),
            trim((string) $content->getType()),
            trim((string) $content->getCategory()),
            trim((string) $content->getDescription()),
            trim($summary),
            implode("\n", $takeaways),
        ], static fn (string $value): bool => trim($value) !== ''));
    }

    /**
     * @param list<float> $targetEmbedding
     */
    private function scoreRelatedContent(Content $target, Content $candidate, array $targetEmbedding): float
    {
        $score = 0.0;

        if ($target->getCategory() !== null && $target->getCategory() !== '' && $target->getCategory() === $candidate->getCategory()) {
            $score += 2.4;
        }

        if ($target->getType() !== null && $target->getType() === $candidate->getType()) {
            $score += 1.1;
        }

        $score += $this->keywordOverlapScore($target, $candidate);
        $score += min(2.4, max(-1.0, $candidate->getScore() * 0.12));
        $score += min(1.8, ($candidate->getUpvotes() ?? 0) * 0.05);

        $ageDays = max(0.0, (time() - ($candidate->getCreatedAt()?->getTimestamp() ?? time())) / 86400);
        $score += max(0.0, 1.4 - min(1.4, $ageDays * 0.04));

        $candidateEmbedding = $candidate->getEmbedding();
        if ($targetEmbedding !== [] && $candidateEmbedding !== [] && count($targetEmbedding) === count($candidateEmbedding)) {
            $score += $this->cosineSimilarity($targetEmbedding, $candidateEmbedding) * 6.0;
        }

        return round($score, 4);
    }

    private function keywordOverlapScore(Content $target, Content $candidate): float
    {
        $targetKeywords = $this->extractKeywords($target);
        $candidateKeywords = $this->extractKeywords($candidate);
        if ($targetKeywords === [] || $candidateKeywords === []) {
            return 0.0;
        }

        $overlap = count(array_intersect($targetKeywords, $candidateKeywords));

        return min(3.0, $overlap * 0.55);
    }

    /**
     * @return list<string>
     */
    private function extractKeywords(Content $content): array
    {
        $text = mb_strtolower(trim(implode(' ', array_filter([
            (string) $content->getTitle(),
            (string) $content->getDescription(),
            (string) $content->getCategory(),
            (string) $content->getAiSummary(),
            implode(' ', $content->getAiTakeaways()),
        ], static fn (string $value): bool => trim($value) !== ''))));

        if ($text === '') {
            return [];
        }

        $parts = preg_split('~[^a-z0-9]+~', $text) ?: [];
        $keywords = [];
        foreach ($parts as $part) {
            if ($part === '' || strlen($part) < 4) {
                continue;
            }

            if (in_array($part, ['with', 'that', 'this', 'from', 'your', 'have', 'will', 'more', 'than', 'into', 'about'], true)) {
                continue;
            }

            $keywords[$part] = $part;
        }

        return array_values($keywords);
    }

    /**
     * @param list<float> $left
     * @param list<float> $right
     */
    public function cosineSimilarity(array $left, array $right): float
    {
        $dot = 0.0;
        $leftNorm = 0.0;
        $rightNorm = 0.0;

        foreach ($left as $index => $value) {
            $rightValue = $right[$index] ?? 0.0;
            $dot += $value * $rightValue;
            $leftNorm += $value * $value;
            $rightNorm += $rightValue * $rightValue;
        }

        if ($leftNorm <= 0.0 || $rightNorm <= 0.0) {
            return 0.0;
        }

        return $dot / (sqrt($leftNorm) * sqrt($rightNorm));
    }

    private function normalizeSummary(mixed $summary): string
    {
        if (!is_scalar($summary)) {
            return '';
        }

        $normalized = trim(preg_replace('~\s+~u', ' ', (string) $summary) ?? '');

        return $normalized !== '' ? mb_substr($normalized, 0, 220) : '';
    }

    /**
     * @return list<string>
     */
    private function normalizeTakeaways(mixed $takeaways): array
    {
        if (!is_array($takeaways)) {
            return [];
        }

        $normalized = [];
        foreach ($takeaways as $takeaway) {
            if (!is_scalar($takeaway)) {
                continue;
            }

            $value = trim(preg_replace('~\s+~u', ' ', (string) $takeaway) ?? '');
            if ($value === '') {
                continue;
            }

            $normalized[] = mb_substr($value, 0, 90);
        }

        $normalized = array_values(array_unique($normalized));

        return array_slice($normalized, 0, 3);
    }

    /**
     * @return list<string>
     */
    private function splitIntoSentences(string $text): array
    {
        $normalized = trim(preg_replace('~\s+~u', ' ', $text) ?? '');
        if ($normalized === '') {
            return [];
        }

        $sentences = preg_split('~(?<=[.!?])\s+~u', $normalized) ?: [];
        $result = [];
        foreach ($sentences as $sentence) {
            $value = trim($sentence);
            if ($value === '') {
                continue;
            }

            $result[] = mb_substr($value, 0, 90);
        }

        return $result;
    }

    private function readEnv(string $name, string $default = ''): string
    {
        $value = $_SERVER[$name] ?? $_ENV[$name] ?? getenv($name);

        return is_string($value) && trim($value) !== '' ? trim($value) : $default;
    }

    private function readFloatEnv(string $name, float $default): float
    {
        $value = $this->readEnv($name, (string) $default);

        return is_numeric($value) ? (float) $value : $default;
    }
}
