<?php

namespace App\Tests\Service;

use App\Service\CurrencyConversionService;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

class CurrencyConversionServiceTest extends TestCase
{
    public function testGetRateUsesFallbackWhenApiKeyIsMissing(): void
    {
        $httpClient = $this->createMock(HttpClientInterface::class);
        $httpClient->expects($this->never())->method('request');

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('info');

        $service = new CurrencyConversionService($httpClient, $logger, '');

        $this->assertSame(0.32, $service->getRate('TND', 'USD'));
    }

    public function testConvertUsesApiRateAndRoundsResult(): void
    {
        $response = $this->createMock(ResponseInterface::class);
        $response
            ->method('toArray')
            ->willReturn([
                'result' => 'success',
                'conversion_rate' => 1.234,
            ]);

        $httpClient = $this->createMock(HttpClientInterface::class);
        $httpClient
            ->expects($this->once())
            ->method('request')
            ->with('GET', $this->stringContains('/pair/TND/EUR'))
            ->willReturn($response);

        $logger = $this->createMock(LoggerInterface::class);

        $service = new CurrencyConversionService($httpClient, $logger, 'api-key');

        $this->assertSame(12.34, $service->convert(10.0, 'TND', 'EUR'));
    }

    public function testConvertBundleSkipsTargetsWithoutRates(): void
    {
        $service = new CurrencyConversionService(
            $this->createMock(HttpClientInterface::class),
            $this->createMock(LoggerInterface::class),
            ''
        );

        $result = $service->convertBundle(100, 'TND', ['usd', 'eur', 'jpy']);

        $this->assertSame([
            'USD' => 32.0,
            'EUR' => 29.0,
        ], $result);
    }

    public function testFormatWithConversionFallsBackToOriginalAmountOnFailure(): void
    {
        $service = new CurrencyConversionService(
            $this->createMock(HttpClientInterface::class),
            $this->createMock(LoggerInterface::class),
            ''
        );

        $this->assertSame('80.00 EUR', $service->formatWithConversion(80, 'EUR', 'JPY'));
    }
}
