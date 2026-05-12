<?php

namespace App\Entity;

use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class CoachingAiPlanSummarizer
{
    private const DEFAULT_MODEL = 'gpt-4o-mini';

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly ?string $apiKey = null,
        private readonly string $model = self::DEFAULT_MODEL,
    ) {
    }

    /**
     * @return array{summary: string, source: string, model: string}
     */
    public function summarizePlan(CoachingPlan $plan): array
    {
        if (!$this->hasApiKey()) {
            return $this->buildFallbackSummary($plan);
        }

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
                            'content' => [
                                [
                                    'type' => 'input_text',
                                    'text' => 'You summarize mental wellness coaching plans for users. Return valid JSON only. Keep the summary short, simple, warm, and clear in 2 or 3 sentences.',
                                ],
                            ],
                        ],
                        [
                            'role' => 'user',
                            'content' => [
                                [
                                    'type' => 'input_text',
                                    'text' => $this->buildPrompt($plan),
                                ],
                            ],
                        ],
                    ],
                    'text' => [
                        'format' => [
                            'type' => 'json_schema',
                            'name' => 'coaching_plan_summary',
                            'strict' => true,
                            'schema' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['summary'],
                                'properties' => [
                                    'summary' => ['type' => 'string'],
                                ],
                            ],
                        ],
                    ],
                    'max_output_tokens' => 180,
                ],
                'timeout' => 20,
            ]);

            $payload = $response->toArray(false);
            $jsonText = $this->extractJsonText($payload);

            if ($jsonText === '') {
                return $this->buildFallbackSummary($plan);
            }

            $decoded = json_decode($jsonText, true, 512, JSON_THROW_ON_ERROR);
            $summary = $this->cleanText((string) ($decoded['summary'] ?? ''), 420);

            if ($summary === '') {
                return $this->buildFallbackSummary($plan);
            }

            return [
                'summary' => $summary,
                'source' => 'openai',
                'model' => $this->model !== '' ? $this->model : self::DEFAULT_MODEL,
            ];
        } catch (\Throwable) {
            return $this->buildFallbackSummary($plan);
        }
    }

    private function hasApiKey(): bool
    {
        return is_string($this->apiKey) && trim($this->apiKey) !== '';
    }

    private function buildPrompt(CoachingPlan $plan): string
    {
        $exerciseLines = [];
        foreach ($plan->getExercises() as $exercise) {
            $exerciseLines[] = sprintf(
                '- %s | %d min | %s | %s',
                $this->cleanText((string) $exercise->getTitle(), 100),
                (int) $exercise->getDuration(),
                $this->cleanText((string) $exercise->getDifficultyLevel(), 40),
                $this->cleanText((string) $exercise->getDescription(), 220)
            );
        }

        return implode("\n", [
            'Summarize this full coaching plan in plain language.',
            'Plan title: ' . $this->cleanText((string) $plan->getTitle(), 120),
            'Plan description: ' . $this->cleanText((string) ($plan->getDescription() ?? ''), 600),
            'Plan goals: ' . $this->cleanText((string) ($plan->getGoals() ?? ''), 600),
            'Exercises:',
            $exerciseLines !== [] ? implode("\n", $exerciseLines) : '- No exercises yet.',
            'Explain what the plan helps with and what kind of exercises the user can expect.',
        ]);
    }

    /**
     * @param mixed $payload
     */
    private function extractJsonText(mixed $payload): string
    {
        if (!is_array($payload)) {
            return '';
        }

        $topLevelText = trim((string) ($payload['output_text'] ?? ''));
        if ($topLevelText !== '') {
            return $topLevelText;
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

    /**
     * @return array{summary: string, source: string, model: string}
     */
    private function buildFallbackSummary(CoachingPlan $plan): array
    {
        $exerciseTitles = [];
        foreach ($plan->getExercises() as $exercise) {
            $exerciseTitles[] = $this->cleanText((string) $exercise->getTitle(), 60);
        }

        $exerciseText = $exerciseTitles === []
            ? 'It does not include exercises yet.'
            : 'It includes exercises such as ' . implode(', ', array_slice($exerciseTitles, 0, 3)) . '.';

        return [
            'summary' => $this->cleanText(
                sprintf(
                    '%s is a coaching plan built to support %s. %s',
                    $this->cleanText((string) $plan->getTitle(), 80),
                    mb_strtolower($this->cleanText((string) ($plan->getGoals() ?: $plan->getDescription() ?: 'steady mental wellness progress'), 150)),
                    $exerciseText
                ),
                420
            ),
            'source' => 'fallback',
            'model' => $this->model !== '' ? $this->model : self::DEFAULT_MODEL,
        ];
    }

    private function cleanText(string $text, int $limit): string
    {
        $text = strip_tags($text);
        $text = preg_replace('/\s+/', ' ', $text) ?? '';

        return mb_substr(trim($text), 0, $limit);
    }
}
