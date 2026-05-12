<?php

namespace App\Service\AI;

class FeedbackInsightService
{
    private const TOPIC_KEYWORDS = [
        'communication' => ['clear', 'unclear', 'explained', 'rushed', 'listen', 'heard', 'understand'],
        'boundaries' => ['boundary', 'boundaries', 'pressure', 'push', 'comfortable', 'avoid'],
        'support' => ['support', 'safe', 'welcoming', 'kind', 'caring', 'heard'],
        'anxiety' => ['anxiety', 'stress', 'panic', 'overwhelmed'],
        'follow_up' => ['follow-up', 'next session', 'homework', 'plan', 'progress'],
    ];

    private const EMOTION_KEYWORDS = [
        'relieved' => ['relieved', 'calm', 'safe', 'better'],
        'frustrated' => ['frustrated', 'annoyed', 'ignored', 'dismissed', 'rushed'],
        'hopeful' => ['hopeful', 'motivated', 'encouraged', 'optimistic'],
        'disappointed' => ['disappointed', 'upset', 'let down', 'bad experience'],
    ];

    /**
     * @return array{
     *     summary: string,
     *     topics: string[],
     *     emotions: string[],
     *     complaints: string[]
     * }
     */
    public function analyzeComment(?string $comment): array
    {
        $text = trim((string) $comment);
        if ($text === '') {
            return [
                'summary' => 'No written feedback was provided.',
                'topics' => [],
                'emotions' => [],
                'complaints' => [],
            ];
        }

        $normalized = mb_strtolower($text);

        $topics = $this->matchKeywords($normalized, self::TOPIC_KEYWORDS);
        $emotions = $this->matchKeywords($normalized, self::EMOTION_KEYWORDS);

        $complaints = [];
        foreach (['rushed', 'ignored', 'unclear', 'pressure', 'dismissed', 'late', 'careless'] as $keyword) {
            if (str_contains($normalized, $keyword)) {
                $complaints[] = $keyword;
            }
        }

        $topicText = $topics !== [] ? implode(', ', $topics) : 'the overall session experience';
        $emotionText = $emotions !== [] ? implode(' and ', $emotions) : 'mixed feelings';

        return [
            'summary' => sprintf('The patient highlighted %s and expressed %s.', $topicText, $emotionText),
            'topics' => $topics,
            'emotions' => $emotions,
            'complaints' => array_values(array_unique($complaints)),
        ];
    }

    /**
     * @param array<string, string[]> $map
     * @return string[]
     */
    private function matchKeywords(string $text, array $map): array
    {
        $matches = [];

        foreach ($map as $label => $keywords) {
            foreach ($keywords as $keyword) {
                if (str_contains($text, $keyword)) {
                    $matches[] = $label;
                    break;
                }
            }
        }

        return $matches;
    }
}
