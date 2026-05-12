<?php

namespace App\Tests\Service;

use App\Service\SentimentAnalysisService;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

class SentimentAnalysisServiceTest extends TestCase
{
    public function testAnalyseUsesLocalFallbackWhenApiKeyIsMissing(): void
    {
        $service = new SentimentAnalysisService(
            $this->createMock(HttpClientInterface::class),
            $this->createMock(LoggerInterface::class),
            ''
        );

        $result = $service->analyse('This felt great and supportive.');

        $this->assertSame('Positive', $result['sentiment']);
        $this->assertGreaterThan(0.0, $result['score']);
    }

    public function testAnalyseUsesApiPayloadWhenConfigured(): void
    {
        $response = $this->createMock(ResponseInterface::class);
        $response
            ->method('toArray')
            ->with(false)
            ->willReturn([
                'result' => 'negative',
                'score' => ['compound' => -0.7],
            ]);

        $httpClient = $this->createMock(HttpClientInterface::class);
        $httpClient
            ->expects($this->once())
            ->method('request')
            ->with(
                'POST',
                $this->stringContains('apilayer.com'),
                $this->callback(fn (array $options): bool => $options['body']['text'] === 'This felt rushed.')
            )
            ->willReturn($response);

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('info');

        $service = new SentimentAnalysisService($httpClient, $logger, 'api-key');

        $result = $service->analyse('This felt rushed.');

        $this->assertSame(['sentiment' => 'Negative', 'score' => 0.7], $result);
    }
}
