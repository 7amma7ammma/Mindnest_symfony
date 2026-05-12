<?php

namespace App\Entity;

use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class CoachingAiRecommender
{
    private const DEFAULT_MODEL = 'gpt-4o-mini';

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly ?string $apiKey = null,
        private readonly string $model = self::DEFAULT_MODEL,
    ) {
    }

    /**
     * @param CoachingPlan[] $plans
     * @return array{
     *     planId:int,
     *     exerciseIds:array<int, int>,
     *     summary:string,
     *     encouragement:string,
     *     source:string
     * }|null
     */
    public function recommend(string $feeling, array $plans): ?array
    {
        $feeling = $this->cleanText($feeling, 500);
        if ($feeling === '') {
            return null;
        }

        $library = $this->buildLibrary($plans);
        if ($library === []) {
            return null;
        }

        if ($this->hasApiKey()) {
            $aiRecommendation = $this->requestRecommendation($feeling, $library);
            if ($aiRecommendation !== null) {
                return $aiRecommendation;
            }
        }

        return $this->buildFallbackRecommendation($feeling, $library);
    }

    private function hasApiKey(): bool
    {
        return is_string($this->apiKey) && trim($this->apiKey) !== '';
    }

    /**
     * @param array<int, array{
     *     planId:int,
     *     title:string,
     *     description:string,
     *     goals:string,
     *     exercises:array<int, array{exerciseId:int,title:string,description:string,difficulty:string,duration:int}>
     * }> $library
     * @return array{
     *     planId:int,
     *     exerciseIds:array<int, int>,
     *     summary:string,
     *     encouragement:string,
     *     source:string
     * }|null
     */
    private function requestRecommendation(string $feeling, array $library): ?array
    {
        try {
            $response = $this->httpClient->request('POST', 'https://api.openai.com/v1/responses', [
                'headers' => [
                    'Authorization' => 'Bearer ' . $this->apiKey,
                    'Content-Type' => 'application/json',
                ],
                'json' => [
                    'model' => $this->model !== '' ? $this->model : self::DEFAULT_MODEL,
                    'input' => [
                        [
                            'role' => 'developer',
                            'content' => [[
                                'type' => 'input_text',
                                'text' => 'You are a mental wellness recommender. Pick the most relevant existing coaching plan and 2 or 3 exercises from the provided library. Return valid JSON only. Use the exact planId and exerciseId values from the library. The summary should explain why the recommendation fits. The encouragement should be short, warm, and practical.',
                            ]],
                        ],
                        [
                            'role' => 'user',
                            'content' => [[
                                'type' => 'input_text',
                                'text' => $this->buildPrompt($feeling, $library),
                            ]],
                        ],
                    ],
                    'text' => [
                        'format' => [
                            'type' => 'json_schema',
                            'name' => 'coaching_recommendation',
                            'strict' => true,
                            'schema' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['planId', 'exerciseIds', 'summary', 'encouragement'],
                                'properties' => [
                                    'planId' => ['type' => 'integer'],
                                    'exerciseIds' => [
                                        'type' => 'array',
                                        'minItems' => 1,
                                        'maxItems' => 3,
                                        'items' => ['type' => 'integer'],
                                    ],
                                    'summary' => ['type' => 'string'],
                                    'encouragement' => ['type' => 'string'],
                                ],
                            ],
                        ],
                    ],
                    'max_output_tokens' => 600,
                ],
                'timeout' => 25,
            ]);

            $payload = $response->toArray(false);
            $jsonText = $this->extractJsonText($payload);
            if ($jsonText === '') {
                return null;
            }

            $decoded = json_decode($jsonText, true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($decoded)) {
                return null;
            }

            $planIds = array_column($library, 'planId');
            $validExerciseIds = [];
            foreach ($library as $plan) {
                foreach ($plan['exercises'] as $exercise) {
                    $validExerciseIds[] = $exercise['exerciseId'];
                }
            }

            $planId = (int) ($decoded['planId'] ?? 0);
            $exerciseIds = array_values(array_filter(array_map('intval', (array) ($decoded['exerciseIds'] ?? []))));
            $exerciseIds = array_values(array_unique(array_filter($exerciseIds, static fn (int $id): bool => in_array($id, $validExerciseIds, true))));

            if (!in_array($planId, $planIds, true) || $exerciseIds === []) {
                return null;
            }

            return [
                'planId' => $planId,
                'exerciseIds' => array_slice($exerciseIds, 0, 3),
                'summary' => $this->cleanText((string) ($decoded['summary'] ?? ''), 500),
                'encouragement' => $this->cleanText((string) ($decoded['encouragement'] ?? ''), 220),
                'source' => 'openai',
            ];
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @param CoachingPlan[] $plans
     * @return array<int, array{
     *     planId:int,
     *     title:string,
     *     description:string,
     *     goals:string,
     *     exercises:array<int, array{exerciseId:int,title:string,description:string,difficulty:string,duration:int}>
     * }>
     */
    private function buildLibrary(array $plans): array
    {
        $library = [];

        foreach ($plans as $plan) {
            if ($plan->getPlanId() === null || $plan->getExercises()->count() === 0) {
                continue;
            }

            $exercises = [];
            foreach ($plan->getExercises() as $exercise) {
                if ($exercise->getExerciseId() === null) {
                    continue;
                }

                $exercises[] = [
                    'exerciseId' => (int) $exercise->getExerciseId(),
                    'title' => $this->cleanText((string) $exercise->getTitle(), 100),
                    'description' => $this->cleanText((string) $exercise->getDescription(), 220),
                    'difficulty' => $this->cleanText((string) $exercise->getDifficultyLevel(), 20),
                    'duration' => (int) $exercise->getDuration(),
                ];
            }

            if ($exercises === []) {
                continue;
            }

            $library[] = [
                'planId' => (int) $plan->getPlanId(),
                'title' => $this->cleanText((string) $plan->getTitle(), 100),
                'description' => $this->cleanText((string) $plan->getDescription(), 240),
                'goals' => $this->cleanText((string) $plan->getGoals(), 240),
                'exercises' => array_slice($exercises, 0, 6),
            ];
        }

        return array_slice($library, 0, 20);
    }

    /**
     * @param array<int, array{
     *     planId:int,
     *     title:string,
     *     description:string,
     *     goals:string,
     *     exercises:array<int, array{exerciseId:int,title:string,description:string,difficulty:string,duration:int}>
     * }> $library
     */
    private function buildPrompt(string $feeling, array $library): string
    {
        return implode("\n", [
            'The patient says: ' . $feeling,
            'Choose one best-fit plan and up to three exercises from this library:',
            json_encode($library, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) ?: '[]',
        ]);
    }

    /**
     * @param array<int, array{
     *     planId:int,
     *     title:string,
     *     description:string,
     *     goals:string,
     *     exercises:array<int, array{exerciseId:int,title:string,description:string,difficulty:string,duration:int}>
     * }> $library
     * @return array{
     *     planId:int,
     *     exerciseIds:array<int, int>,
     *     summary:string,
     *     encouragement:string,
     *     source:string
     * }
     */
    private function buildFallbackRecommendation(string $feeling, array $library): array
    {
        $needles = $this->extractKeywords($feeling);
        $bestPlan = $library[0];
        $bestScore = -1;

        foreach ($library as $plan) {
            $haystack = mb_strtolower($plan['title'] . ' ' . $plan['description'] . ' ' . $plan['goals']);
            $score = $this->scoreText($haystack, $needles);
            if ($score > $bestScore) {
                $bestScore = $score;
                $bestPlan = $plan;
            }
        }

        $exerciseScores = [];
        foreach ($bestPlan['exercises'] as $exercise) {
            $haystack = mb_strtolower($exercise['title'] . ' ' . $exercise['description']);
            $exerciseScores[] = [
                'exerciseId' => $exercise['exerciseId'],
                'title' => $exercise['title'],
                'score' => $this->scoreText($haystack, $needles),
            ];
        }

        usort($exerciseScores, static fn (array $a, array $b): int => $b['score'] <=> $a['score']);
        $exerciseIds = array_column(array_slice($exerciseScores, 0, min(3, count($exerciseScores))), 'exerciseId');

        return [
            'planId' => $bestPlan['planId'],
            'exerciseIds' => $exerciseIds,
            'summary' => sprintf(
                'This plan fits your current state because it focuses on %s and gives you exercises that are easier to start right away.',
                $this->inferFocus($bestPlan)
            ),
            'encouragement' => 'Start with one exercise only. A small step is enough to create momentum today.',
            'source' => 'fallback',
        ];
    }

    /**
     * @return string[]
     */
    private function extractKeywords(string $text): array
    {
        $text = mb_strtolower($text);
        $words = preg_split('/[^a-z0-9]+/i', $text) ?: [];
        $words = array_filter($words, static fn (string $word): bool => mb_strlen($word) >= 4);

        return array_values(array_unique($words));
    }

    /**
     * @param string[] $needles
     */
    private function scoreText(string $haystack, array $needles): int
    {
        $score = 0;

        foreach ($needles as $needle) {
            if (str_contains($haystack, $needle)) {
                $score += 3;
            }
        }

        foreach ([
            'anxiety' => ['anxiety', 'panic', 'stress', 'calm', 'ground'],
            'focus' => ['focus', 'concentr', 'attention', 'clarity'],
            'burnout' => ['burnout', 'energy', 'fatigue', 'drained', 'overwhelm'],
            'sleep' => ['sleep', 'rest', 'night', 'wind-down'],
            'confidence' => ['confidence', 'self', 'hesitation', 'brave'],
        ] as $group) {
            foreach ($group as $word) {
                if (str_contains($haystack, $word)) {
                    $score++;
                }
            }
        }

        return $score;
    }

    /**
     * @param array{
     *     planId:int,
     *     title:string,
     *     description:string,
     *     goals:string,
     *     exercises:array<int, array{exerciseId:int,title:string,description:string,difficulty:string,duration:int}>
     * } $plan
     */
    private function inferFocus(array $plan): string
    {
        $text = mb_strtolower($plan['title'] . ' ' . $plan['goals']);

        return match (true) {
            str_contains($text, 'anxiety'), str_contains($text, 'panic'), str_contains($text, 'calm') => 'calming anxious thoughts and grounding your attention',
            str_contains($text, 'focus'), str_contains($text, 'concentr') => 'rebuilding focus and reducing mental clutter',
            str_contains($text, 'sleep'), str_contains($text, 'rest') => 'slowing down and preparing your mind for rest',
            str_contains($text, 'confidence') => 'rebuilding confidence through smaller doable actions',
            str_contains($text, 'energy'), str_contains($text, 'burnout') => 'reducing overload and recovering energy gently',
            default => 'steadying your thoughts and giving you something practical to do next',
        };
    }

    /**
     * @param mixed $payload
     */
    private function extractJsonText(mixed $payload): string
    {
        if (!is_array($payload)) {
            return '';
        }

        $topLevel = trim((string) ($payload['output_text'] ?? ''));
        if ($topLevel !== '') {
            return $topLevel;
        }

        $output = $payload['output'] ?? null;
        if (!is_array($output)) {
            return '';
        }

        $chunks = [];
        foreach ($output as $message) {
            if (!is_array($message)) {
                continue;
            }

            $content = $message['content'] ?? null;
            if (!is_array($content)) {
                continue;
            }

            foreach ($content as $item) {
                if (!is_array($item)) {
                    continue;
                }

                $text = trim((string) ($item['text'] ?? ''));
                if ($text !== '') {
                    $chunks[] = $text;
                }
            }
        }

        return trim(implode("\n", $chunks));
    }

    private function cleanText(string $text, int $limit): string
    {
        $text = strip_tags($text);
        $text = preg_replace('/\s+/', ' ', $text) ?? '';
        $text = trim($text);

        return mb_substr($text, 0, $limit);
    }
}
