<?php

namespace App\Service;

class CrisisSupportService
{
    /**
     * @return array{
     *     flagged: bool,
     *     severity: string,
     *     matches: array<int, string>,
     *     message: string,
     *     resources: array<int, string>
     * }
     */
    public function analyze(string $content): array
    {
        $normalized = strtolower($content);

        $highRiskSignals = [
            'suicide',
            'kill myself',
            'kill',
            'end my life',
            'want to die',
            'self harm',
            'hurt myself',
            'no reason to live',
            'better off dead',
        ];

        $mediumRiskSignals = [
            'hopeless',
            'worthless',
            'cannot go on',
            'give up',
            'numb',
            'empty inside',
            'panic all the time',
            'falling apart',
        ];

        $matches = [];
        $severity = 'none';

        foreach ($highRiskSignals as $signal) {
            if (str_contains($normalized, $signal)) {
                $matches[] = $signal;
                $severity = 'high';
            }
        }

        if ($severity !== 'high') {
            foreach ($mediumRiskSignals as $signal) {
                if (str_contains($normalized, $signal)) {
                    $matches[] = $signal;
                    $severity = 'medium';
                }
            }
        }

        $matches = array_values(array_unique($matches));
        $flagged = $severity !== 'none';

        $message = match ($severity) {
            'high' => 'Your entry contains language that may suggest immediate emotional risk. Please reach out to a trusted person or emergency support right away.',
            'medium' => 'Your entry contains language linked to emotional distress. Extra support may help today.',
            default => 'No crisis signals detected.',
        };

        $resources = $flagged
            ? [
                'Call or text 988 for the Suicide & Crisis Lifeline.',
                'Contact a trusted friend, family member, or therapist now.',
                'If you are in immediate danger, call local emergency services.',
            ]
            : [];

        return [
            'flagged' => $flagged,
            'severity' => $severity,
            'matches' => $matches,
            'message' => $message,
            'resources' => $resources,
        ];
    }
}
