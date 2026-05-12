<?php

namespace App\Service;

use Psr\Log\LoggerInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Analyses the sentiment of a piece of text using the APILayer
 * "Sentiment Analysis" endpoint.
 *
 * API key: stored in APILAYER_API_KEY env variable.
 * Docs:    https://apilayer.com/marketplace/sentiment-analysis-api
 *
 * Returns one of: Positive | Negative | Neutral | Mixed
 */
class SentimentAnalysisService
{
    private const ENDPOINT = 'https://api.apilayer.com/sentiment/analysis';

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly LoggerInterface $logger,
        private readonly string $apiKey,
    ) {}

    /**
     * Analyses the sentiment of the given text.
     *
     * @return array{sentiment: string, score: float}
     *         e.g. ['sentiment' => 'Positive', 'score' => 0.92]
     *         Returns ['sentiment' => 'Neutral', 'score' => 0.0] on failure
     *         so callers never need to handle null.
     */
    public function analyse(string $text): array
    {
        if (trim($text) === '') {
            return ['sentiment' => 'Neutral', 'score' => 0.0];
        }

        if (trim($this->apiKey) === '') {
            return $this->analyseLocally($text);
        }

        try {
            $response = $this->httpClient->request('POST', self::ENDPOINT, [
                'headers' => [
                    'apikey'       => $this->apiKey,
                    'Content-Type' => 'application/x-www-form-urlencoded',
                ],
                'body' => ['text' => $text],
            ]);

            $data = $response->toArray(false); // false = don't throw on 4xx/5xx

            if (isset($data['error'])) {
                throw new \RuntimeException('APILayer error: ' . $data['error']);
            }

            // APILayer returns: {"ok": true, "result": "Positive", "score": {"compound": 0.7, ...}}
            $sentiment = (string) ($data['result'] ?? 'Neutral');
            $score     = (float) ($data['score']['compound'] ?? $data['score'] ?? 0.0);

            // Normalise the label
            $sentiment = $this->normalise($sentiment);

            $this->logger->info(sprintf(
                'SentimentAnalysis: "%s…" → %s (%.2f)',
                mb_substr($text, 0, 40),
                $sentiment,
                $score,
            ));

            return ['sentiment' => $sentiment, 'score' => abs($score)];
        } catch (\Throwable $e) {
            $this->logger->error('SentimentAnalysisService failed: ' . $e->getMessage());
            // Fail gracefully — feedback saves regardless
            return $this->analyseLocally($text);
        }
    }

    private function normalise(string $raw): string
    {
        $map = [
            'positive' => 'Positive',
            'negative' => 'Negative',
            'neutral'  => 'Neutral',
            'mixed'    => 'Mixed',
        ];
        return $map[strtolower($raw)] ?? 'Neutral';
    }

    /**
     * Demo-safe fallback for when APILayer is not configured or not reachable.
     *
     * @return array{sentiment: string, score: float}
     */
    private function analyseLocally(string $text): array
    {
        $lower = mb_strtolower($text);
        $positiveWords = ['good', 'great', 'helpful', 'calm', 'better', 'excellent', 'amazing', 'supportive', 'comfortable', 'love', 'positive'];
        $negativeWords = ['bad', 'rushed', 'unclear', 'worse', 'awful', 'angry', 'sad', 'stress', 'stressed', 'panic', 'anxious', 'not good', 'not helpful'];

        $positive = 0;
        foreach ($positiveWords as $word) {
            if (str_contains($lower, $word)) {
                ++$positive;
            }
        }

        $negative = 0;
        foreach ($negativeWords as $word) {
            if (str_contains($lower, $word)) {
                ++$negative;
            }
        }

        if ($positive > 0 && $negative > 0) {
            return ['sentiment' => 'Mixed', 'score' => min(1.0, ($positive + $negative) / 6)];
        }

        if ($positive > $negative) {
            return ['sentiment' => 'Positive', 'score' => min(1.0, $positive / 4)];
        }

        if ($negative > $positive) {
            return ['sentiment' => 'Negative', 'score' => min(1.0, $negative / 4)];
        }

        return ['sentiment' => 'Neutral', 'score' => 0.35];
    }
}
