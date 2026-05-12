<?php

namespace App\Tests\Service;

use App\Service\CoachingQuoteService;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class CoachingQuoteServiceTest extends TestCase
{
    public function testGetDailyQuoteFallsBackWhenApiFails(): void
    {
        $httpClient = $this->createMock(HttpClientInterface::class);
        $httpClient
            ->expects(self::once())
            ->method('request')
            ->willThrowException(new class('API unavailable') extends \RuntimeException implements TransportExceptionInterface {
            });

        $service = new CoachingQuoteService($httpClient);

        $quote = $service->getDailyQuote();

        self::assertArrayHasKey('text', $quote);
        self::assertArrayHasKey('author', $quote);
        self::assertNotSame('', trim($quote['text']));
        self::assertSame('MindNest', $quote['author']);
    }
}
