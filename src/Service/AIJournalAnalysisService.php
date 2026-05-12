<?php

namespace App\Service;

use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class AIJournalAnalysisService
{
    private string $provider;
    private string $anthropicApiKey;
    private string $geminiApiKey;
    private string $geminiBaseUrl;
    private string $geminiModel;
    private string $ollamaUrl;
    private string $ollamaModel;

    public function __construct(
        private HttpClientInterface $httpClient,
        private ParameterBagInterface $params,
        private LoggerInterface $logger,
    ) {
        $provider = strtolower($this->getStringParam('ai_provider'));
        $this->provider = in_array($provider, ['gemini', 'anthropic', 'ollama'], true) ? $provider : 'gemini';
        $this->anthropicApiKey = $this->getStringParam('anthropic_api_key');
        $this->geminiApiKey = $this->getStringParam('gemini_api_key');
        $this->geminiBaseUrl = rtrim($this->getStringParam('gemini_base_url'), '/');
        $this->geminiModel = $this->getStringParam('gemini_model');
        $this->ollamaUrl = rtrim($this->getStringParam('ollama_base_url'), '/');
        $this->ollamaModel = $this->getStringParam('ollama_model');
    }

    /**
     * Analyze journal entry mood using a real AI provider when configured.
     * Returns structured mood analysis with insights.
     *
     * @return array{
     *     success:bool,
     *     analysis:array<string, mixed>,
     *     provider:string,
     *     error?:string
     * }
     */
    public function analyzeMood(string $journalTitle, string $journalContent): array
    {
        $systemPrompt = <<<'PROMPT'
You are an expert mental health analyst specializing in journal entry analysis.
Your role is to:
1. Identify the primary emotional mood
2. Detect emotional patterns and triggers
3. Provide compassionate, non-judgmental insights
4. Suggest constructive reflection points

Respond with ONLY a JSON object (no markdown, no code blocks) with this exact structure:
{
    "primaryMood": "string (one of: Happy, Sad, Anxious, Stressed, Angry, Calm, Neutral, Depressed, Excited, Overwhelmed)",
    "moodIntensity": number (1-10),
    "emotionalTones": ["array of detected emotions"],
    "triggers": ["identified emotional triggers or causes"],
    "patterns": ["recurring patterns or themes"],
    "positiveFocuses": ["positive aspects mentioned"],
    "insights": "string (concise, compassionate analysis)",
    "suggestedReflection": "string (constructive reflection point)",
    "wellnessRecommendation": "string (specific, actionable suggestion)",
    "riskIndicators": ["array of concerning elements if any, empty if none"],
    "isUrgent": boolean
}
PROMPT;

        $userPrompt = <<<PROMPT
Please analyze this journal entry for emotional content and mental health patterns:

Title: {$journalTitle}

Content:
{$journalContent}

Provide a detailed emotional analysis in JSON format.
PROMPT;

        try {
            $provider = $this->resolveProvider();
            $analysis = match ($provider) {
                'gemini' => $this->analyzeWithGemini($systemPrompt, $userPrompt),
                'anthropic' => $this->analyzeWithAnthropic($systemPrompt, $userPrompt),
                default => $this->analyzeWithOllama($systemPrompt, $userPrompt),
            };

            return [
                'success' => true,
                'analysis' => $analysis,
                'provider' => $provider,
            ];
        } catch (\Throwable $e) {
            $this->logger->warning('AI journal analysis failed', [
                'provider' => $this->provider,
                'error' => $e->getMessage(),
            ]);

            return [
                'success' => false,
                'error' => $e->getMessage(),
                'analysis' => $this->getFallbackAnalysis($journalTitle, $journalContent),
                'provider' => 'fallback',
            ];
        }
    }

    /**
     * Generate AI-powered journaling prompts based on user's patterns.
     *
     * @param list<array{title:string, content:string}> $recentEntries
     * @return array{
     *     prompts:list<array{prompt:string, focus:string, difficulty:string}>,
     *     theme:string,
     *     encouragement:string
     * }
     */
    public function generateJournalPrompts(array $recentEntries): array
    {
        $entriesSummary = implode("\n\n", array_map(
            fn (array $entry): string => "Title: {$entry['title']}\nContent: {$entry['content']}",
            array_slice($recentEntries, 0, 5)
        ));

        $prompt = <<<PROMPT
Based on these recent journal entries, generate 3 thoughtful journaling prompts to help the user explore their emotions deeper:

{$entriesSummary}

Respond with ONLY a JSON object:
{
    "prompts": [
        {
            "prompt": "string (engaging question or reflection starter)",
            "focus": "string (what aspect this explores)",
            "difficulty": "string (easy, medium, deep)"
        }
    ],
    "theme": "string (overall theme detected)",
    "encouragement": "string (motivational message)"
}
PROMPT;

        try {
            $result = $this->runJsonPrompt($prompt);

            return $this->normalizePromptPayload($result);
        } catch (\Throwable $e) {
            $this->logger->warning('AI prompt generation failed', [
                'provider' => $this->provider,
                'error' => $e->getMessage(),
            ]);

            return $this->getFallbackPrompts();
        }
    }

    /**
     * Analyze emotional patterns across multiple entries.
     *
     * @param list<array{title:string, content:string}> $entries
     * @return array{
     *     dominantMood:string,
     *     moodFrequency:array<string, int>,
     *     commonTriggers:array<string, int>,
     *     topPatterns:array<string, int>,
     *     trend:array<string, mixed>,
     *     analysisCount:int
     * }
     */
    public function analyzeEmotionalTrends(array $entries): array
    {
        $analysisResults = [];
        $moodFrequency = [];
        $triggers = [];
        $patterns = [];

        foreach ($entries as $entry) {
            $analysis = $this->analyzeMood($entry['title'], $entry['content']);

            $analysisPayload = $analysis['analysis'];
            if ($analysisPayload === []) {
                continue;
            }

            $mood = $analysisPayload['primaryMood'] ?? 'Neutral';
            $moodFrequency[$mood] = ($moodFrequency[$mood] ?? 0) + 1;
            $triggers = array_merge($triggers, $analysisPayload['triggers'] ?? []);
            $patterns = array_merge($patterns, $analysisPayload['patterns'] ?? []);
            $analysisResults[] = $analysisPayload;
        }

        arsort($moodFrequency);
        $dominantMood = (string) (array_key_first($moodFrequency) ?? 'Neutral');

        $trendPrompt = sprintf(
            "Based on these mood analyses, provide a brief trend summary:\n\nMoods: %s\nCommon Triggers: %s\nPatterns: %s\n\nRespond with JSON:\n{\n    \"trend\": \"string (upward, downward, stable, volatile)\",\n    \"summary\": \"string (brief summary of emotional state)\",\n    \"recommendations\": [\"actionable suggestions\"],\n    \"supportNeeded\": boolean\n}",
            json_encode($moodFrequency, JSON_THROW_ON_ERROR),
            json_encode(array_count_values($triggers), JSON_THROW_ON_ERROR),
            json_encode(array_count_values($patterns), JSON_THROW_ON_ERROR)
        );

        try {
            $trendData = $this->runJsonPrompt($trendPrompt);
        } catch (\Throwable) {
            $trendData = [
                'trend' => 'stable',
                'summary' => 'Continue monitoring your emotional patterns.',
                'recommendations' => ['Regular journaling helps track progress'],
                'supportNeeded' => false,
            ];
        }

        return [
            'dominantMood' => $dominantMood,
            'moodFrequency' => $moodFrequency,
            'commonTriggers' => $this->normalizeStringCounts(array_slice(array_count_values($triggers), 0, 5, true)),
            'topPatterns' => $this->normalizeStringCounts(array_slice(array_count_values($patterns), 0, 5, true)),
            'trend' => $trendData,
            'analysisCount' => count($analysisResults),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function analyzeWithAnthropic(string $systemPrompt, string $userPrompt): array
    {
        if ($this->anthropicApiKey === '') {
            throw new \RuntimeException('Anthropic provider selected but ANTHROPIC_API_KEY is not configured.');
        }

        $response = $this->httpClient->request('POST', 'https://api.anthropic.com/v1/messages', [
            'headers' => [
                'x-api-key' => $this->anthropicApiKey,
                'anthropic-version' => '2023-06-01',
                'content-type' => 'application/json',
            ],
            'json' => [
                'model' => 'claude-3-5-sonnet-latest',
                'max_tokens' => 1500,
                'system' => $systemPrompt,
                'messages' => [
                    [
                        'role' => 'user',
                        'content' => $userPrompt,
                    ],
                ],
            ],
            'timeout' => 60,
        ]);

        $payload = $response->toArray(false);
        $responseText = $payload['content'][0]['text'] ?? '';
        $analysis = $this->decodeJsonPayload($responseText, 'Anthropic');

        return $analysis;
    }

    /**
     * @return array<string, mixed>
     */
    private function analyzeWithGemini(string $systemPrompt, string $userPrompt): array
    {
        if ($this->geminiApiKey === '') {
            throw new \RuntimeException('Gemini provider selected but GEMINI_API_KEY is not configured.');
        }

        if ($this->geminiBaseUrl === '' || $this->geminiModel === '') {
            throw new \RuntimeException('Gemini provider selected but GEMINI_BASE_URL or GEMINI_MODEL is not configured.');
        }

        $endpoint = sprintf(
            '%s/models/%s:generateContent?key=%s',
            $this->geminiBaseUrl,
            rawurlencode($this->geminiModel),
            urlencode($this->geminiApiKey)
        );

        $response = $this->httpClient->request('POST', $endpoint, [
            'json' => [
                'contents' => [
                    [
                        'parts' => [
                            [
                                'text' => $systemPrompt . "\n\n" . $userPrompt,
                            ],
                        ],
                    ],
                ],
                'generationConfig' => [
                    'responseMimeType' => 'application/json',
                ],
            ],
            'timeout' => 60,
        ]);

        $payload = $response->toArray(false);
        $responseText = $payload['candidates'][0]['content']['parts'][0]['text'] ?? '';
        $analysis = $this->decodeJsonPayload($responseText, 'Gemini');

        return $analysis;
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeJsonPayload(mixed $payloadText, string $providerName): array
    {
        if (!is_string($payloadText) || trim($payloadText) === '') {
            throw new \RuntimeException($providerName . ' returned an empty response.');
        }

        $content = trim($payloadText);

        // Some models wrap JSON in markdown fences; strip them before decoding.
        if (preg_match('/```(?:json)?\s*(.*?)\s*```/is', $content, $matches) === 1) {
            $content = trim($matches[1]);
        }

        $analysis = json_decode($content, true);

        if (!is_array($analysis)) {
            throw new \RuntimeException('Invalid JSON response from ' . $providerName . '.');
        }

        return $analysis;
    }

    /**
     * @return array<string, mixed>
     */
    private function analyzeWithOllama(string $systemPrompt, string $userPrompt): array
    {
        if ($this->ollamaUrl === '' || $this->ollamaModel === '') {
            throw new \RuntimeException('Ollama provider selected but OLLAMA_BASE_URL or OLLAMA_MODEL is not configured.');
        }

        $response = $this->httpClient->request('POST', $this->ollamaUrl . '/api/chat', [
            'json' => [
                'model' => $this->ollamaModel,
                'stream' => false,
                'format' => 'json',
                'messages' => [
                    ['role' => 'system', 'content' => $systemPrompt],
                    ['role' => 'user', 'content' => $userPrompt],
                ],
            ],
            'timeout' => 60,
        ]);

        $payload = $response->toArray(false);
        if (isset($payload['error']) && is_string($payload['error']) && trim($payload['error']) !== '') {
            throw new \RuntimeException('Ollama error: ' . $payload['error']);
        }

        $content = $payload['message']['content'] ?? null;

        if (!is_string($content) || trim($content) === '') {
            throw new \RuntimeException('Ollama returned an empty response.');
        }

        $analysis = json_decode($content, true);
        if (!is_array($analysis)) {
            throw new \RuntimeException('Invalid JSON response from Ollama.');
        }

        return $analysis;
    }

    /**
     * @return array<string, mixed>
     */
    private function runJsonPrompt(string $prompt): array
    {
        $provider = $this->resolveProvider();

        return match ($provider) {
            'gemini' => $this->analyzeWithGemini('Respond with valid JSON only.', $prompt),
            'anthropic' => $this->analyzeWithAnthropic('Respond with valid JSON only.', $prompt),
            default => $this->analyzeWithOllama('Respond with valid JSON only.', $prompt),
        };
    }

    private function resolveProvider(): string
    {
        if ($this->provider === 'gemini' && $this->geminiApiKey !== '' && $this->geminiBaseUrl !== '' && $this->geminiModel !== '') {
            return 'gemini';
        }

        if ($this->provider === 'anthropic' && $this->anthropicApiKey !== '') {
            return 'anthropic';
        }

        if ($this->provider === 'ollama' && $this->ollamaUrl !== '' && $this->ollamaModel !== '') {
            return 'ollama';
        }

        if ($this->geminiApiKey !== '' && $this->geminiBaseUrl !== '' && $this->geminiModel !== '') {
            return 'gemini';
        }

        if ($this->anthropicApiKey !== '') {
            return 'anthropic';
        }

        if ($this->ollamaUrl !== '' && $this->ollamaModel !== '') {
            return 'ollama';
        }

        throw new \RuntimeException('No AI provider is configured. Falling back to local journal insights.');
    }

    private function getStringParam(string $name): string
    {
        $value = $this->params->get($name);

        return is_scalar($value) ? trim((string) $value) : '';
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{
     *     prompts:list<array{prompt:string, focus:string, difficulty:string}>,
     *     theme:string,
     *     encouragement:string
     * }
     */
    private function normalizePromptPayload(array $payload): array
    {
        $prompts = [];
        $rawPrompts = $payload['prompts'] ?? [];

        if (is_array($rawPrompts)) {
            foreach ($rawPrompts as $prompt) {
                if (!is_array($prompt)) {
                    continue;
                }

                $promptText = isset($prompt['prompt']) && is_scalar($prompt['prompt']) ? trim((string) $prompt['prompt']) : '';
                $focus = isset($prompt['focus']) && is_scalar($prompt['focus']) ? trim((string) $prompt['focus']) : '';
                $difficulty = isset($prompt['difficulty']) && is_scalar($prompt['difficulty']) ? trim((string) $prompt['difficulty']) : 'medium';

                if ($promptText === '' || $focus === '') {
                    continue;
                }

                $prompts[] = [
                    'prompt' => $promptText,
                    'focus' => $focus,
                    'difficulty' => $difficulty !== '' ? $difficulty : 'medium',
                ];
            }
        }

        if ($prompts === []) {
            return $this->getFallbackPrompts();
        }

        $theme = isset($payload['theme']) && is_scalar($payload['theme']) ? trim((string) $payload['theme']) : 'Self-Discovery';
        $encouragement = isset($payload['encouragement']) && is_scalar($payload['encouragement']) ? trim((string) $payload['encouragement']) : 'Keep journaling - your insights matter.';

        return [
            'prompts' => $prompts,
            'theme' => $theme !== '' ? $theme : 'Self-Discovery',
            'encouragement' => $encouragement !== '' ? $encouragement : 'Keep journaling - your insights matter.',
        ];
    }

    /**
     * @param array<int|string, int> $counts
     * @return array<string, int>
     */
    private function normalizeStringCounts(array $counts): array
    {
        $normalized = [];

        foreach ($counts as $key => $count) {
            $normalized[(string) $key] = (int) $count;
        }

        return $normalized;
    }

    /**
     * @return array{
     *     prompts:list<array{prompt:string, focus:string, difficulty:string}>,
     *     theme:string,
     *     encouragement:string
     * }
     */
    private function getFallbackPrompts(): array
    {
        return [
            'prompts' => [
                [
                    'prompt' => 'What was the most meaningful moment in your recent reflections?',
                    'focus' => 'Gratitude and meaning',
                    'difficulty' => 'medium',
                ],
                [
                    'prompt' => 'Which situation has been taking the most energy from you lately, and what would make it feel a little lighter?',
                    'focus' => 'Stress patterns',
                    'difficulty' => 'deep',
                ],
                [
                    'prompt' => 'When you felt even a little more grounded recently, what helped create that shift?',
                    'focus' => 'Positive signals',
                    'difficulty' => 'easy',
                ],
            ],
            'theme' => 'Self-Discovery',
            'encouragement' => 'Keep journaling - your insights matter.',
        ];
    }

    /**
     * Fallback analysis if AI call fails.
     *
     * @return array{
     *     primaryMood:string,
     *     moodIntensity:int,
     *     emotionalTones:list<string>,
     *     triggers:list<string>,
     *     patterns:list<string>,
     *     positiveFocuses:list<string>,
     *     insights:string,
     *     suggestedReflection:string,
     *     wellnessRecommendation:string,
     *     riskIndicators:list<string>,
     *     isUrgent:bool
     * }
     */
    private function getFallbackAnalysis(string $title, string $content): array
    {
        $text = strtolower($title . ' ' . $content);

        $moodKeywords = [
            'happy' => ['happy', 'great', 'wonderful', 'awesome', 'excited', 'joy', 'love'],
            'sad' => ['sad', 'depressed', 'down', 'terrible', 'awful', 'hurt', 'devastated'],
            'anxious' => ['anxious', 'worry', 'nervous', 'scared', 'afraid', 'panic'],
            'stressed' => ['stressed', 'overwhelmed', 'pressure', 'busy', 'rush', 'chaos'],
            'calm' => ['calm', 'peaceful', 'serene', 'relaxed', 'quiet'],
        ];

        $detectedMood = 'Neutral';
        foreach ($moodKeywords as $mood => $keywords) {
            foreach ($keywords as $keyword) {
                if (str_contains($text, $keyword)) {
                    $detectedMood = ucfirst($mood);
                    break 2;
                }
            }
        }

        return [
            'primaryMood' => $detectedMood,
            'moodIntensity' => 5,
            'emotionalTones' => [$detectedMood],
            'triggers' => [],
            'patterns' => [],
            'positiveFocuses' => [],
            'insights' => 'AI provider unavailable, so a basic local fallback analysis was used.',
            'suggestedReflection' => 'Take time to reflect on what you wrote.',
            'wellnessRecommendation' => 'Practice self-care and mindfulness.',
            'riskIndicators' => [],
            'isUrgent' => false,
        ];
    }
}
