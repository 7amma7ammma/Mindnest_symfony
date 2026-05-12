<?php

namespace App\Tests\Service;

use App\Service\AIJournalAnalysisService;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

class AIJournalAnalysisServiceTest extends TestCase
{
    private function createService(
        array $parameters = [],
        ?HttpClientInterface $httpClient = null,
        ?LoggerInterface $logger = null
    ): AIJournalAnalysisService {
        $defaultParameters = [
            'ai_provider' => '',
            'anthropic_api_key' => '',
            'gemini_api_key' => '',
            'gemini_base_url' => '',
            'gemini_model' => '',
            'ollama_base_url' => '',
            'ollama_model' => '',
        ];

        $parameters = array_merge($defaultParameters, $parameters);

        $params = $this->createMock(ParameterBagInterface::class);
        $params
            ->method('get')
            ->willReturnCallback(static fn (string $name): mixed => $parameters[$name] ?? '');

        return new AIJournalAnalysisService(
            $httpClient ?? $this->createMock(HttpClientInterface::class),
            $params,
            $logger ?? $this->createMock(LoggerInterface::class)
        );
    }

    private function createJsonResponse(array $payload): ResponseInterface
    {
        $response = $this->createMock(ResponseInterface::class);

        $response
            ->method('toArray')
            ->with(false)
            ->willReturn($payload);

        return $response;
    }

    public function testAnalyzeMoodUsesFallbackWhenNoProviderIsConfigured(): void
    {
        $logger = $this->createMock(LoggerInterface::class);

        $logger
            ->expects($this->once())
            ->method('warning')
            ->with(
                $this->equalTo('AI journal analysis failed'),
                $this->arrayHasKey('error')
            );

        $service = $this->createService([], null, $logger);

        $result = $service->analyzeMood(
            'Feeling anxious',
            'I feel anxious and worried about tomorrow.'
        );

        $this->assertFalse($result['success']);
        $this->assertSame('fallback', $result['provider']);
        $this->assertArrayHasKey('error', $result);
        $this->assertSame('Anxious', $result['analysis']['primaryMood']);
        $this->assertSame(5, $result['analysis']['moodIntensity']);
        $this->assertFalse($result['analysis']['isUrgent']);
    }

    public function testAnalyzeMoodReturnsGeminiAnalysisWhenGeminiIsConfigured(): void
    {
        $geminiPayload = [
            'primaryMood' => 'Calm',
            'moodIntensity' => 4,
            'emotionalTones' => ['calm', 'reflective'],
            'triggers' => ['quiet evening'],
            'patterns' => ['self-reflection'],
            'positiveFocuses' => ['gratitude'],
            'insights' => 'The entry shows a calm and reflective emotional state.',
            'suggestedReflection' => 'What helped you feel grounded today?',
            'wellnessRecommendation' => 'Continue using quiet evening reflection.',
            'riskIndicators' => [],
            'isUrgent' => false,
        ];

        $httpClient = $this->createMock(HttpClientInterface::class);

        $httpClient
            ->expects($this->once())
            ->method('request')
            ->with(
                $this->equalTo('POST'),
                $this->stringContains('/models/gemini-test:generateContent?key=test-key'),
                $this->arrayHasKey('json')
            )
            ->willReturn($this->createJsonResponse([
                'candidates' => [
                    [
                        'content' => [
                            'parts' => [
                                [
                                    'text' => json_encode($geminiPayload),
                                ],
                            ],
                        ],
                    ],
                ],
            ]));

        $service = $this->createService([
            'ai_provider' => 'gemini',
            'gemini_api_key' => 'test-key',
            'gemini_base_url' => 'https://generativelanguage.googleapis.com/v1beta',
            'gemini_model' => 'gemini-test',
        ], $httpClient);

        $result = $service->analyzeMood(
            'A peaceful day',
            'Today felt calm and quiet. I had time to reflect.'
        );

        $this->assertTrue($result['success']);
        $this->assertSame('gemini', $result['provider']);
        $this->assertSame('Calm', $result['analysis']['primaryMood']);
        $this->assertSame(4, $result['analysis']['moodIntensity']);
        $this->assertSame('The entry shows a calm and reflective emotional state.', $result['analysis']['insights']);
    }

    public function testAnalyzeMoodFallsBackWhenGeminiReturnsInvalidJson(): void
    {
        $httpClient = $this->createMock(HttpClientInterface::class);

        $httpClient
            ->expects($this->once())
            ->method('request')
            ->willReturn($this->createJsonResponse([
                'candidates' => [
                    [
                        'content' => [
                            'parts' => [
                                [
                                    'text' => 'not valid json',
                                ],
                            ],
                        ],
                    ],
                ],
            ]));

        $logger = $this->createMock(LoggerInterface::class);
        $logger
            ->expects($this->once())
            ->method('warning');

        $service = $this->createService([
            'ai_provider' => 'gemini',
            'gemini_api_key' => 'test-key',
            'gemini_base_url' => 'https://generativelanguage.googleapis.com/v1beta',
            'gemini_model' => 'gemini-test',
        ], $httpClient, $logger);

        $result = $service->analyzeMood(
            'Bad day',
            'I feel sad and down.'
        );

        $this->assertFalse($result['success']);
        $this->assertSame('fallback', $result['provider']);
        $this->assertSame('Sad', $result['analysis']['primaryMood']);
    }

    public function testGenerateJournalPromptsUsesFallbackWhenNoProviderIsConfigured(): void
    {
        $service = $this->createService();

        $result = $service->generateJournalPrompts([
            [
                'title' => 'Stress at school',
                'content' => 'I felt overwhelmed by exams.',
            ],
        ]);

        $this->assertSame('Self-Discovery', $result['theme']);
        $this->assertSame('Keep journaling - your insights matter.', $result['encouragement']);
        $this->assertCount(3, $result['prompts']);

        $this->assertArrayHasKey('prompt', $result['prompts'][0]);
        $this->assertArrayHasKey('focus', $result['prompts'][0]);
        $this->assertArrayHasKey('difficulty', $result['prompts'][0]);
    }

    public function testGenerateJournalPromptsReturnsNormalizedGeminiPrompts(): void
    {
        $httpClient = $this->createMock(HttpClientInterface::class);

        $payload = [
            'prompts' => [
                [
                    'prompt' => 'What helped you feel calmer today?',
                    'focus' => 'Calm moments',
                    'difficulty' => 'easy',
                ],
                [
                    'prompt' => 'What situation created the most pressure?',
                    'focus' => 'Stress triggers',
                    'difficulty' => 'medium',
                ],
                [
                    'prompt' => 'What would support you tomorrow?',
                    'focus' => 'Planning support',
                    'difficulty' => 'deep',
                ],
            ],
            'theme' => 'Stress Awareness',
            'encouragement' => 'Small reflections can create meaningful clarity.',
        ];

        $httpClient
            ->expects($this->once())
            ->method('request')
            ->willReturn($this->createJsonResponse([
                'candidates' => [
                    [
                        'content' => [
                            'parts' => [
                                [
                                    'text' => json_encode($payload),
                                ],
                            ],
                        ],
                    ],
                ],
            ]));

        $service = $this->createService([
            'ai_provider' => 'gemini',
            'gemini_api_key' => 'test-key',
            'gemini_base_url' => 'https://generativelanguage.googleapis.com/v1beta',
            'gemini_model' => 'gemini-test',
        ], $httpClient);

        $result = $service->generateJournalPrompts([
            [
                'title' => 'Exam pressure',
                'content' => 'I felt stressed but I tried to stay organized.',
            ],
        ]);

        $this->assertSame('Stress Awareness', $result['theme']);
        $this->assertSame('Small reflections can create meaningful clarity.', $result['encouragement']);
        $this->assertCount(3, $result['prompts']);
        $this->assertSame('What helped you feel calmer today?', $result['prompts'][0]['prompt']);
        $this->assertSame('Calm moments', $result['prompts'][0]['focus']);
        $this->assertSame('easy', $result['prompts'][0]['difficulty']);
    }

    public function testAnalyzeEmotionalTrendsUsesFallbackMoodAnalysis(): void
    {
        $service = $this->createService();

        $result = $service->analyzeEmotionalTrends([
            [
                'title' => 'Happy day',
                'content' => 'I felt happy and excited today.',
            ],
            [
                'title' => 'Stressful exam',
                'content' => 'I felt stressed and overwhelmed.',
            ],
            [
                'title' => 'Another happy moment',
                'content' => 'I was happy about my progress.',
            ],
        ]);

        $this->assertSame('Happy', $result['dominantMood']);
        $this->assertSame(2, $result['moodFrequency']['Happy']);
        $this->assertSame(1, $result['moodFrequency']['Stressed']);
        $this->assertSame(3, $result['analysisCount']);

        $this->assertArrayHasKey('trend', $result['trend']);
        $this->assertArrayHasKey('summary', $result['trend']);
        $this->assertArrayHasKey('recommendations', $result['trend']);
        $this->assertArrayHasKey('supportNeeded', $result['trend']);
    }
}