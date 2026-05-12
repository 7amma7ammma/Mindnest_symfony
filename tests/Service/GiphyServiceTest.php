<?php

namespace App\Tests\Service;

use App\Service\GiphyService;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

class GiphyServiceTest extends TestCase
{
    public function testSearchReturnsMappedGifPayloads(): void
    {
        $response = $this->createMock(ResponseInterface::class);
        $response
            ->method('toArray')
            ->with(false)
            ->willReturn([
                'data' => [
                    [
                        'id' => 'gif-1',
                        'title' => 'Breathing GIF',
                        'images' => [
                            'fixed_height' => ['url' => 'https://cdn.example/gif-1.gif'],
                            'fixed_height_small_still' => ['url' => 'https://cdn.example/gif-1.jpg'],
                        ],
                    ],
                    [
                        'id' => 'gif-2',
                        'title' => 'Skip me',
                        'images' => [],
                    ],
                ],
            ]);

        $httpClient = $this->createMock(HttpClientInterface::class);
        $httpClient
            ->expects($this->once())
            ->method('request')
            ->with(
                'GET',
                'https://api.giphy.test/gifs/search',
                $this->callback(fn (array $options): bool => $options['query']['limit'] === 12 && $options['query']['q'] === 'calm')
            )
            ->willReturn($response);

        $params = $this->createMock(ParameterBagInterface::class);
        $params
            ->method('get')
            ->willReturnMap([
                ['giphy_api_key', 'giphy-key'],
                ['giphy_api_base_url', 'https://api.giphy.test'],
            ]);

        $service = new GiphyService($httpClient, $params);

        $results = $service->search('calm');

        $this->assertSame([[
            'id' => 'gif-1',
            'url' => 'https://cdn.example/gif-1.gif',
            'preview' => 'https://cdn.example/gif-1.jpg',
            'title' => 'Breathing GIF',
        ]], $results);
    }

    public function testSearchReturnsEmptyArrayWhenConfigurationIsMissing(): void
    {
        $httpClient = $this->createMock(HttpClientInterface::class);
        $httpClient->expects($this->never())->method('request');

        $params = $this->createMock(ParameterBagInterface::class);
        $params
            ->method('get')
            ->willReturnMap([
                ['giphy_api_key', ''],
                ['giphy_api_base_url', 'https://api.giphy.test'],
            ]);

        $service = new GiphyService($httpClient, $params);

        $this->assertSame([], $service->search('calm'));
    }
}
