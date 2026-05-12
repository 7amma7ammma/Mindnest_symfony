<?php

namespace App\Service;

use Symfony\Contracts\HttpClient\HttpClientInterface;

class CommentInsightService
{
    public function __construct(private readonly HttpClientInterface $httpClient)
    {
    }

    /**
     * @return array{
     *     sentimentLabel:string,
     *     sentimentScore:float,
     *     moderationStatus:string,
     *     moderationReason:?string
     * }
     */
    public function analyze(string $text): array
    {
        $normalized = trim($text);
        if ($normalized === '') {
            return $this->buildFallbackInsight($normalized);
        }

        $fallback = $this->buildFallbackInsight($normalized);
        $sentiment = [
            'sentimentLabel' => $fallback['sentimentLabel'],
            'sentimentScore' => $fallback['sentimentScore'],
        ];
        $moderation = [
            'moderationStatus' => $fallback['moderationStatus'],
            'moderationReason' => $fallback['moderationReason'],
        ];

        $huggingFaceKey = $this->readEnv('HUGGINGFACE_API_KEY', $this->readEnv('HF_TOKEN'));
        if ($huggingFaceKey !== '') {
            try {
                $sentiment = $this->analyzeSentimentWithHuggingFace($normalized, $huggingFaceKey);
            } catch (\Throwable) {
                // Fall back to the local heuristic sentiment if HF inference is unavailable.
            }
        }

        $openAiKey = $this->readEnv('OPENAI_API_KEY');
        if ($openAiKey !== '') {
            try {
                $openAiInsight = $this->analyzeWithOpenAi($normalized, $openAiKey);
            $moderation = [
                'moderationStatus' => $openAiInsight['moderationStatus'],
                'moderationReason' => $openAiInsight['moderationReason'],
            ];
            } catch (\Throwable) {
                // Keep the HF or heuristic result when API access is unavailable.
            }
        }

        return $sentiment + $moderation;
    }

    /**
     * @return array{
     *     sentimentLabel:string,
     *     sentimentScore:float,
     *     moderationStatus:string,
     *     moderationReason:?string
     * }
     */
    private function analyzeWithOpenAi(string $text, string $apiKey): array
    {
        $response = $this->httpClient->request('POST', 'https://api.openai.com/v1/chat/completions', [
            'headers' => [
                'Authorization' => 'Bearer ' . $apiKey,
                'Content-Type' => 'application/json',
            ],
            'json' => [
                'model' => $this->readEnv('OPENAI_MODERATION_MODEL', 'gpt-4o-mini'),
                'response_format' => ['type' => 'json_object'],
                'messages' => [
                    [
                        'role' => 'system',
                        'content' => 'You classify short community comments. Return compact JSON with keys sentimentLabel (positive|neutral|negative), sentimentScore (-1 to 1), moderationStatus (approved|flagged), moderationReason (nullable short string). Flag harassment, hate, sexual content, self-harm encouragement, threats, spam, or external links that require admin review.',
                    ],
                    [
                        'role' => 'user',
                        'content' => $text,
                    ],
                ],
                'temperature' => 0.1,
            ],
        ]);

        $payload = $response->toArray(false);
        $content = (string) ($payload['choices'][0]['message']['content'] ?? '');
        $decoded = json_decode($content, true);
        if (!is_array($decoded)) {
            throw new \RuntimeException('Invalid moderation payload.');
        }

        $label = $this->normalizeSentimentLabel((string) ($decoded['sentimentLabel'] ?? 'neutral'));
        $score = $this->normalizeSentimentScore((float) ($decoded['sentimentScore'] ?? 0));
        $status = $this->normalizeModerationStatus((string) ($decoded['moderationStatus'] ?? 'approved'));
        $reason = $this->normalizeModerationReason($decoded['moderationReason'] ?? null);

        return [
            'sentimentLabel' => $label,
            'sentimentScore' => $score,
            'moderationStatus' => $status,
            'moderationReason' => $reason,
        ];
    }

    /**
     * @return array{
     *     sentimentLabel:string,
     *     sentimentScore:float
     * }
     */
    private function analyzeSentimentWithHuggingFace(string $text, string $apiKey): array
    {
        $model = $this->readEnv('HUGGINGFACE_SENTIMENT_MODEL', 'cardiffnlp/twitter-roberta-base-sentiment-latest');
        $response = $this->httpClient->request('POST', 'https://router.huggingface.co/hf-inference/models/' . rawurlencode($model), [
            'headers' => [
                'Authorization' => 'Bearer ' . $apiKey,
                'Content-Type' => 'application/json',
            ],
            'json' => [
                'inputs' => $text,
                'parameters' => [
                    'top_k' => 3,
                    'function_to_apply' => 'softmax',
                ],
            ],
        ]);

        $payload = $response->toArray(false);
        $predictions = $this->normalizeHuggingFacePredictions($payload);
        if ($predictions === []) {
            throw new \RuntimeException('Invalid Hugging Face sentiment payload.');
        }

        $positiveScore = 0.0;
        $negativeScore = 0.0;
        $neutralScore = 0.0;
        $bestLabel = 'neutral';
        $bestScore = -1.0;

        foreach ($predictions as $prediction) {
            $rawLabel = strtolower(trim((string) $prediction['label']));
            $score = max(0.0, min(1.0, (float) $prediction['score']));
            $label = $this->mapHuggingFaceLabel($rawLabel);

            if ($label === 'positive') {
                $positiveScore = max($positiveScore, $score);
            } elseif ($label === 'negative') {
                $negativeScore = max($negativeScore, $score);
            } else {
                $neutralScore = max($neutralScore, $score);
            }

            if ($score > $bestScore) {
                $bestScore = $score;
                $bestLabel = $label;
            }
        }

        $score = $this->normalizeSentimentScore($positiveScore - $negativeScore);
        $label = $bestLabel;

        if ($bestLabel !== 'neutral' && $bestScore < 0.55) {
            $label = 'neutral';
        } elseif ($bestLabel === 'neutral' && $neutralScore < 0.4 && abs($score) >= 0.2) {
            $label = $score > 0 ? 'positive' : 'negative';
        }

        if (abs($score) < 0.16) {
            $label = 'neutral';
        }

        return [
            'sentimentLabel' => $this->normalizeSentimentLabel($label),
            'sentimentScore' => $score,
        ];
    }

    /**
     * @return array{
     *     sentimentLabel:string,
     *     sentimentScore:float,
     *     moderationStatus:string,
     *     moderationReason:?string
     * }
     */
    private function buildFallbackInsight(string $text): array
    {
        $positiveWords = [
            'good', 'great', 'helpful', 'calm', 'thanks', 'thank you', 'love', 'useful', 'excellent',
            'nice', 'better', 'amazing', 'supportive', 'clear', 'relaxing',
        ];
        $negativeWords = [
            'bad', 'awful', 'hate', 'terrible', 'useless', 'boring', 'angry', 'worse', 'annoying',
            'stupid', 'fake', 'trash', 'worthless',
        ];
        $flaggedWords = [
            'kill yourself', 'kys', 'idiot', 'moron', 'retard', 'hate you', 'dumb', 'bitch', 'bastard',
            'f***', 'shit', 'asshole', 'die', 'terrorist',
        ];
        $linkHints = ['http://', 'https://', 'www.'];
        $spamHints = ['.com', 'telegram', 'whatsapp'];

        $lower = mb_strtolower($text);
        $positiveHits = $this->countMatches($lower, $positiveWords);
        $negativeHits = $this->countMatches($lower, $negativeWords);
        $flaggedHits = $this->countMatches($lower, $flaggedWords);
        $linkHits = $this->countMatches($lower, $linkHints);
        $spamHits = $this->countMatches($lower, $spamHints);

        $rawScore = ($positiveHits * 0.24) - ($negativeHits * 0.28) - ($flaggedHits * 0.45);
        $sentimentScore = $this->normalizeSentimentScore($rawScore);
        $sentimentLabel = $sentimentScore > 0.2 ? 'positive' : ($sentimentScore < -0.2 ? 'negative' : 'neutral');

        $moderationStatus = 'approved';
        $moderationReason = null;

        if ($flaggedHits > 0) {
            $moderationStatus = 'flagged';
            $moderationReason = 'Potentially abusive language detected.';
        } elseif ($linkHits > 0) {
            $moderationStatus = 'flagged';
            $moderationReason = 'External links require admin review.';
        } elseif ($spamHits >= 2) {
            $moderationStatus = 'flagged';
            $moderationReason = 'Possible promotional or spam-style comment.';
        }

        return [
            'sentimentLabel' => $sentimentLabel,
            'sentimentScore' => $sentimentScore,
            'moderationStatus' => $moderationStatus,
            'moderationReason' => $moderationReason,
        ];
    }

    /**
     * @return list<array{label:string, score:float}>
     */
    private function normalizeHuggingFacePredictions(mixed $payload): array
    {
        if (!is_array($payload)) {
            return [];
        }

        if (isset($payload['label'], $payload['score'])) {
            return [[
                'label' => (string) $payload['label'],
                'score' => (float) $payload['score'],
            ]];
        }

        $predictions = [];
        foreach ($payload as $item) {
            if (is_array($item) && isset($item['label'], $item['score'])) {
                $predictions[] = [
                    'label' => (string) $item['label'],
                    'score' => (float) $item['score'],
                ];
                continue;
            }

            if (is_array($item)) {
                foreach ($item as $nested) {
                    if (is_array($nested) && isset($nested['label'], $nested['score'])) {
                        $predictions[] = [
                            'label' => (string) $nested['label'],
                            'score' => (float) $nested['score'],
                        ];
                    }
                }
            }
        }

        return $predictions;
    }

    private function mapHuggingFaceLabel(string $label): string
    {
        return match ($label) {
            'positive', 'pos', 'label_2', '2 stars', '3 stars', '4 stars', '5 stars' => 'positive',
            'negative', 'neg', 'label_0', '0 stars', '1 star', '1 stars' => 'negative',
            'neutral', 'label_1', '2 star' => 'neutral',
            default => str_contains($label, 'pos') ? 'positive' : (str_contains($label, 'neg') ? 'negative' : 'neutral'),
        };
    }

    /**
     * @param list<string> $needles
     */
    private function countMatches(string $haystack, array $needles): int
    {
        $hits = 0;
        foreach ($needles as $needle) {
            if ($needle !== '' && str_contains($haystack, $needle)) {
                $hits++;
            }
        }

        return $hits;
    }

    private function normalizeSentimentLabel(string $label): string
    {
        $normalized = strtolower(trim($label));

        return match ($normalized) {
            'positive', 'neutral', 'negative' => $normalized,
            default => 'neutral',
        };
    }

    private function normalizeSentimentScore(float $score): float
    {
        return max(-1.0, min(1.0, round($score, 3)));
    }

    private function normalizeModerationStatus(string $status): string
    {
        $normalized = strtolower(trim($status));

        return $normalized === 'flagged' ? 'flagged' : 'approved';
    }

    private function normalizeModerationReason(mixed $reason): ?string
    {
        if (!is_scalar($reason)) {
            return null;
        }

        $normalized = trim((string) $reason);

        return $normalized !== '' ? mb_substr($normalized, 0, 255) : null;
    }

    private function readEnv(string $name, string $default = ''): string
    {
        $value = $_SERVER[$name] ?? $_ENV[$name] ?? getenv($name);

        return is_string($value) && trim($value) !== '' ? trim($value) : $default;
    }
}
