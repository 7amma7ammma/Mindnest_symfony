<?php

namespace App\Tests\Service;

use App\Service\CommentInsightService;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

class CommentInsightServiceTest extends TestCase
{
    private array $serverBackup = [];
    private array $envBackup = [];

    protected function setUp(): void
    {
        $this->serverBackup = $_SERVER;
        $this->envBackup = $_ENV;

        $this->clearAiEnvironment();
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->serverBackup;
        $_ENV = $this->envBackup;

        putenv('OPENAI_API_KEY');
        putenv('HF_TOKEN');
        putenv('HUGGINGFACE_API_KEY');
        putenv('HUGGINGFACE_SENTIMENT_MODEL');
        putenv('OPENAI_MODERATION_MODEL');
    }

    private function clearAiEnvironment(): void
    {
        unset(
            $_SERVER['OPENAI_API_KEY'],
            $_SERVER['HF_TOKEN'],
            $_SERVER['HUGGINGFACE_API_KEY'],
            $_SERVER['HUGGINGFACE_SENTIMENT_MODEL'],
            $_SERVER['OPENAI_MODERATION_MODEL'],
            $_ENV['OPENAI_API_KEY'],
            $_ENV['HF_TOKEN'],
            $_ENV['HUGGINGFACE_API_KEY'],
            $_ENV['HUGGINGFACE_SENTIMENT_MODEL'],
            $_ENV['OPENAI_MODERATION_MODEL']
        );

        putenv('OPENAI_API_KEY');
        putenv('HF_TOKEN');
        putenv('HUGGINGFACE_API_KEY');
        putenv('HUGGINGFACE_SENTIMENT_MODEL');
        putenv('OPENAI_MODERATION_MODEL');
    }

    private function createService(?HttpClientInterface $httpClient = null): CommentInsightService
    {
        return new CommentInsightService(
            $httpClient ?? $this->createMock(HttpClientInterface::class)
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

    public function testAnalyzeReturnsNeutralFallbackForEmptyComment(): void
    {
        $httpClient = $this->createMock(HttpClientInterface::class);

        $httpClient
            ->expects($this->never())
            ->method('request');

        $service = $this->createService($httpClient);

        $result = $service->analyze('   ');

        $this->assertSame('neutral', $result['sentimentLabel']);
        $this->assertSame(0.0, $result['sentimentScore']);
        $this->assertSame('approved', $result['moderationStatus']);
        $this->assertNull($result['moderationReason']);
    }

    public function testAnalyzeReturnsPositiveFallbackInsight(): void
    {
        $service = $this->createService();

        $result = $service->analyze('This was a great and helpful comment, thank you.');

        $this->assertSame('positive', $result['sentimentLabel']);
        $this->assertGreaterThan(0.2, $result['sentimentScore']);
        $this->assertSame('approved', $result['moderationStatus']);
        $this->assertNull($result['moderationReason']);
    }

    public function testAnalyzeReturnsNegativeFallbackInsight(): void
    {
        $service = $this->createService();

        $result = $service->analyze('This is bad, awful and useless.');

        $this->assertSame('negative', $result['sentimentLabel']);
        $this->assertLessThan(-0.2, $result['sentimentScore']);
        $this->assertSame('approved', $result['moderationStatus']);
        $this->assertNull($result['moderationReason']);
    }

    public function testAnalyzeFlagsAbusiveLanguageWithFallback(): void
    {
        $service = $this->createService();

        $result = $service->analyze('You are an idiot and this is trash.');

        $this->assertSame('negative', $result['sentimentLabel']);
        $this->assertSame('flagged', $result['moderationStatus']);
        $this->assertSame('Potentially abusive language detected.', $result['moderationReason']);
    }

    public function testAnalyzeFlagsExternalLinksWithFallback(): void
    {
        $service = $this->createService();

        $result = $service->analyze('Check this link https://example.com for more info.');

        $this->assertSame('flagged', $result['moderationStatus']);
        $this->assertSame('External links require admin review.', $result['moderationReason']);
    }

    public function testAnalyzeFlagsSpamStyleCommentWithFallback(): void
    {
        $service = $this->createService();

        $result = $service->analyze('Join my whatsapp group and visit example.com now.');

        $this->assertSame('flagged', $result['moderationStatus']);
        $this->assertSame('Possible promotional or spam-style comment.', $result['moderationReason']);
    }

    public function testAnalyzeUsesHuggingFaceSentimentWhenTokenExists(): void
    {
        $_SERVER['HUGGINGFACE_API_KEY'] = 'hf-test-token';

        $httpClient = $this->createMock(HttpClientInterface::class);

        $httpClient
            ->expects($this->once())
            ->method('request')
            ->with(
                $this->equalTo('POST'),
                $this->stringContains('https://router.huggingface.co/hf-inference/models/'),
                $this->callback(function (array $options): bool {
                    return isset($options['headers']['Authorization'])
                        && $options['headers']['Authorization'] === 'Bearer hf-test-token'
                        && $options['json']['inputs'] === 'I love this helpful feature.'
                        && $options['json']['parameters']['top_k'] === 3;
                })
            )
            ->willReturn($this->createJsonResponse([
                [
                    'label' => 'positive',
                    'score' => 0.92,
                ],
                [
                    'label' => 'neutral',
                    'score' => 0.05,
                ],
                [
                    'label' => 'negative',
                    'score' => 0.03,
                ],
            ]));

        $service = $this->createService($httpClient);

        $result = $service->analyze('I love this helpful feature.');

        $this->assertSame('positive', $result['sentimentLabel']);
        $this->assertSame(0.89, $result['sentimentScore']);
        $this->assertSame('approved', $result['moderationStatus']);
        $this->assertNull($result['moderationReason']);
    }

    public function testAnalyzeFallsBackWhenHuggingFaceFails(): void
    {
        $_SERVER['HUGGINGFACE_API_KEY'] = 'hf-test-token';

        $httpClient = $this->createMock(HttpClientInterface::class);

        $httpClient
            ->expects($this->once())
            ->method('request')
            ->willThrowException(new \RuntimeException('HF unavailable'));

        $service = $this->createService($httpClient);

        $result = $service->analyze('This is great and useful.');

        $this->assertSame('positive', $result['sentimentLabel']);
        $this->assertSame('approved', $result['moderationStatus']);
    }

    public function testAnalyzeUsesOpenAiModerationWhenApiKeyExists(): void
    {
        $_SERVER['OPENAI_API_KEY'] = 'openai-test-key';

        $openAiPayload = [
            'sentimentLabel' => 'negative',
            'sentimentScore' => -0.75,
            'moderationStatus' => 'flagged',
            'moderationReason' => 'Threatening language detected.',
        ];

        $httpClient = $this->createMock(HttpClientInterface::class);

        $httpClient
            ->expects($this->once())
            ->method('request')
            ->with(
                $this->equalTo('POST'),
                $this->equalTo('https://api.openai.com/v1/chat/completions'),
                $this->callback(function (array $options): bool {
                    return isset($options['headers']['Authorization'])
                        && $options['headers']['Authorization'] === 'Bearer openai-test-key'
                        && $options['json']['model'] === 'gpt-4o-mini'
                        && $options['json']['response_format']['type'] === 'json_object';
                })
            )
            ->willReturn($this->createJsonResponse([
                'choices' => [
                    [
                        'message' => [
                            'content' => json_encode($openAiPayload),
                        ],
                    ],
                ],
            ]));

        $service = $this->createService($httpClient);

        $result = $service->analyze('You should be reviewed by admins.');

        $this->assertSame('neutral', $result['sentimentLabel']);
        $this->assertSame(0.0, $result['sentimentScore']);
        $this->assertSame('flagged', $result['moderationStatus']);
        $this->assertSame('Threatening language detected.', $result['moderationReason']);
    }

    public function testAnalyzeFallsBackWhenOpenAiReturnsInvalidJson(): void
    {
        $_SERVER['OPENAI_API_KEY'] = 'openai-test-key';

        $httpClient = $this->createMock(HttpClientInterface::class);

        $httpClient
            ->expects($this->once())
            ->method('request')
            ->willReturn($this->createJsonResponse([
                'choices' => [
                    [
                        'message' => [
                            'content' => 'not valid json',
                        ],
                    ],
                ],
            ]));

        $service = $this->createService($httpClient);

        $result = $service->analyze('This is helpful and calm.');

        $this->assertSame('positive', $result['sentimentLabel']);
        $this->assertSame('approved', $result['moderationStatus']);
        $this->assertNull($result['moderationReason']);
    }

    public function testAnalyzeCombinesHuggingFaceSentimentAndOpenAiModeration(): void
    {
        $_SERVER['HUGGINGFACE_API_KEY'] = 'hf-test-token';
        $_SERVER['OPENAI_API_KEY'] = 'openai-test-key';

        $httpClient = $this->createMock(HttpClientInterface::class);

        $httpClient
            ->expects($this->exactly(2))
            ->method('request')
            ->willReturnCallback(function (string $method, string $url, array $options): ResponseInterface {
                if (str_contains($url, 'huggingface.co')) {
                    return $this->createJsonResponse([
                        [
                            'label' => 'positive',
                            'score' => 0.88,
                        ],
                        [
                            'label' => 'neutral',
                            'score' => 0.08,
                        ],
                        [
                            'label' => 'negative',
                            'score' => 0.04,
                        ],
                    ]);
                }

                return $this->createJsonResponse([
                    'choices' => [
                        [
                            'message' => [
                                'content' => json_encode([
                                    'sentimentLabel' => 'neutral',
                                    'sentimentScore' => 0,
                                    'moderationStatus' => 'flagged',
                                    'moderationReason' => 'External link requires review.',
                                ]),
                            ],
                        ],
                    ],
                ]);
            });

        $service = $this->createService($httpClient);

        $result = $service->analyze('This is helpful but check my link.');

        $this->assertSame('positive', $result['sentimentLabel']);
        $this->assertSame(0.84, $result['sentimentScore']);
        $this->assertSame('flagged', $result['moderationStatus']);
        $this->assertSame('External link requires review.', $result['moderationReason']);
    }
}