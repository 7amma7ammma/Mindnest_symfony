<?php

namespace App\Service;

use App\Entity\User;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class UserInsightService
{
    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly LoggerInterface $logger,
        private readonly string $openAiApiKey,
        private readonly string $openAiModel,
    ) {
    }

    /**
     * @param array{
     *     patient_sessions?: int,
     *     therapist_sessions?: int,
     *     feedbacks?: int,
     *     comments?: int,
     *     plans?: int,
     *     avg_rating?: float|string|null
     * } $stats
     * @param array<int, array{
     *     therapist: User,
     *     fit_label?: string,
     *     score: int,
     *     rating?: float|int|string|null,
     *     completed_sessions: int
     * }> $matches
     * @param array{
     *     score?: int,
     *     missing?: list<string>
     * } $profileHealth
     */
    public function buildSummary(User $user, array $stats, array $matches, array $profileHealth): string
    {
        if ($this->openAiApiKey === '') {
            return $this->buildFallbackSummary($user, $stats, $matches, $profileHealth);
        }

        try {
            $response = $this->httpClient->request('POST', 'https://api.openai.com/v1/responses', [
                'headers' => [
                    'Authorization' => 'Bearer ' . $this->openAiApiKey,
                    'Content-Type' => 'application/json',
                ],
                'json' => [
                    'model' => $this->openAiModel,
                    'input' => [[
                        'role' => 'user',
                        'content' => [[
                            'type' => 'input_text',
                            'text' => $this->buildPrompt($user, $stats, $matches, $profileHealth),
                        ]],
                    ]],
                ],
                'timeout' => 20,
            ]);

            $payload = $response->toArray(false);
            $summary = trim($this->extractText($payload));

            return $summary !== '' ? $summary : $this->buildFallbackSummary($user, $stats, $matches, $profileHealth);
        } catch (\Throwable $exception) {
            $this->logger->warning('OpenAI insight generation failed, using fallback summary.', [
                'user_id' => $user->getId(),
                'error' => $exception->getMessage(),
            ]);

            return $this->buildFallbackSummary($user, $stats, $matches, $profileHealth);
        }
    }

    /**
     * @param array{
     *     patient_sessions?: int,
     *     therapist_sessions?: int,
     *     feedbacks?: int,
     *     comments?: int,
     *     plans?: int,
     *     avg_rating?: float|string|null
     * } $stats
     * @param array<int, array{
     *     therapist: User,
     *     fit_label?: string,
     *     score: int,
     *     rating?: float|int|string|null,
     *     completed_sessions: int
     * }> $matches
     * @param array{
     *     score?: int,
     *     missing?: list<string>
     * } $profileHealth
     */
    public function buildFallbackSummary(User $user, array $stats, array $matches, array $profileHealth): string
    {
        $lines = [];
        $lines[] = sprintf(
            '%s has a %d%% complete profile and the account is currently marked as %s.',
            $user->getName(),
            $profileHealth['score'] ?? 0,
            $user->isActive() ? 'active' : 'inactive'
        );

        if ($user->requiresManualApproval()) {
            $lines[] = sprintf(
                'Professional review status is %s, so credential quality and profile clarity remain operational priorities.',
                strtolower(str_replace('_', ' ', $user->getVerificationStatus()))
            );
        }

        if ($user->isPatient()) {
            $lines[] = sprintf(
                'The patient record shows %d therapy session%s, %d submitted feedback item%s, and an average patient-side rating of %s.',
                $stats['patient_sessions'] ?? 0,
                (($stats['patient_sessions'] ?? 0) === 1 ? '' : 's'),
                $stats['feedbacks'] ?? 0,
                (($stats['feedbacks'] ?? 0) === 1 ? '' : 's'),
                $stats['avg_rating'] ?? 'N/A'
            );

            if ($matches !== []) {
                $top = $matches[0];
                $lines[] = sprintf(
                    'The leading therapist recommendation is %s, currently assessed as a %s with a compatibility score of %d%%.',
                    $top['therapist']->getName(),
                    strtolower($top['fit_label'] ?? 'recommended'),
                    $top['score']
                );
            } else {
                $lines[] = 'No therapist recommendation is currently available because there are no approved therapist profiles ready for assignment.';
            }
        } elseif ($user->isTherapist()) {
            $lines[] = sprintf(
                'This therapist profile currently reflects %d managed session%s with a stated specialization in %s.',
                $stats['therapist_sessions'] ?? 0,
                (($stats['therapist_sessions'] ?? 0) === 1 ? '' : 's'),
                $user->getSpecialization() ?: 'not specified'
            );
        } elseif ($user->isCoach()) {
            $lines[] = sprintf(
                'This coach profile currently owns %d coaching plan%s and should keep specialization plus supporting credentials current to strengthen review readiness.',
                $stats['plans'] ?? 0,
                (($stats['plans'] ?? 0) === 1 ? '' : 's')
            );
        } else {
            $lines[] = sprintf(
                'This administrator account is linked to %d comment%s and remains positioned to supervise approvals and account quality from the back office.',
                $stats['comments'] ?? 0,
                (($stats['comments'] ?? 0) === 1 ? '' : 's')
            );
        }

        if (($profileHealth['missing'] ?? []) !== []) {
            $lines[] = 'Priority next steps: ' . implode(', ', array_slice($profileHealth['missing'], 0, 3)) . '.';
        } else {
            $lines[] = 'No immediate profile-completion gap is currently blocking the account.';
        }

        return implode(' ', $lines);
    }

    /**
     * @param array{
     *     patient_sessions?: int,
     *     therapist_sessions?: int,
     *     feedbacks?: int,
     *     comments?: int,
     *     plans?: int,
     *     avg_rating?: float|string|null
     * } $stats
     * @param array<int, array{
     *     therapist: User,
     *     fit_label?: string,
     *     score: int,
     *     rating?: float|int|string|null,
     *     completed_sessions: int
     * }> $matches
     * @param array{
     *     score?: int,
     *     missing?: list<string>
     * } $profileHealth
     */
    private function buildPrompt(User $user, array $stats, array $matches, array $profileHealth): string
    {
        $matchSummary = [];

        foreach (array_slice($matches, 0, 3) as $match) {
            $matchSummary[] = sprintf(
                '%s (score %d, rating %s, completed sessions %d)',
                $match['therapist']->getName(),
                $match['score'],
                $match['rating'] ?? 'N/A',
                $match['completed_sessions']
            );
        }

        return sprintf(
            "Write a professional care-operations profile insight for a mental wellness platform user.\nRole: %s\nName: %s\nActive: %s\nVerification status: %s\nSpecialization: %s\nPreferred therapist gender: %s\nProfile completion score: %d\nMissing items: %s\nStats: %s\nTop therapist matches: %s\nRequirements:\n- Write 3 to 4 polished sentences in plain text.\n- Use a professional dashboard tone, not marketing language.\n- Summarize current status, engagement indicators, and one practical next step.\n- If the user is a patient, mention recommendation quality or care continuity.\n- If the user is a professional, mention readiness, positioning, or review state.\n- Do not use bullet points, headings, or quotation marks.",
            $user->getRole(),
            $user->getName(),
            $user->isActive() ? 'yes' : 'no',
            $user->getVerificationStatus(),
            $user->getSpecialization() ?: 'none',
            $user->getPreferredTherapistGender() ?: 'none',
            $profileHealth['score'] ?? 0,
            implode(', ', $profileHealth['missing'] ?? []),
            json_encode($stats, JSON_THROW_ON_ERROR),
            $matchSummary !== [] ? implode('; ', $matchSummary) : 'none available'
        );
    }

    /**
     * @param array{
     *     output?: list<array{
     *         content?: list<array{
     *             type?: string|null,
     *             text?: string|null
     *         }>
     *     }>
     * } $payload
     */
    private function extractText(array $payload): string
    {
        $segments = [];

        foreach (($payload['output'] ?? []) as $item) {
            foreach (($item['content'] ?? []) as $content) {
                if (($content['type'] ?? null) === 'output_text' && isset($content['text'])) {
                    $segments[] = (string) $content['text'];
                }
            }
        }

        return implode("\n", $segments);
    }
}
