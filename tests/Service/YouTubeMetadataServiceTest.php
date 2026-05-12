<?php

namespace App\Tests\Service;

use App\Service\ContentEmbedService;
use App\Service\YouTubeMetadataService;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

class YouTubeMetadataServiceTest extends TestCase
{
    private array $serverBackup = [];
    private array $envBackup = [];

    protected function setUp(): void
    {
        $this->serverBackup = $_SERVER;
        $this->envBackup = $_ENV;
        unset($_SERVER['YOUTUBE_API_KEY'], $_ENV['YOUTUBE_API_KEY']);
        putenv('YOUTUBE_API_KEY');
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->serverBackup;
        $_ENV = $this->envBackup;
        putenv('YOUTUBE_API_KEY');
    }

    public function testFetchByUrlUsesYouTubeDataApiWhenKeyExists(): void
    {
        $_SERVER['YOUTUBE_API_KEY'] = 'yt-key';

        $response = $this->createMock(ResponseInterface::class);
        $response
            ->method('toArray')
            ->with(false)
            ->willReturn([
                'items' => [[
                    'snippet' => [
                        'title' => 'Breathing exercise',
                        'description' => 'Helpful video',
                        'thumbnails' => [
                            'high' => ['url' => 'https://img.example/high.jpg'],
                        ],
                    ],
                ]],
            ]);

        $httpClient = $this->createMock(HttpClientInterface::class);
        $httpClient
            ->expects($this->once())
            ->method('request')
            ->with(
                'GET',
                'https://www.googleapis.com/youtube/v3/videos',
                $this->callback(fn (array $options): bool => $options['query']['id'] === 'abc123')
            )
            ->willReturn($response);

        $embedService = $this->createMock(ContentEmbedService::class);
        $embedService->method('extractYoutubeVideoId')->willReturn('abc123');

        $service = new YouTubeMetadataService($httpClient, $embedService);

        $result = $service->fetchByUrl('https://www.youtube.com/watch?v=abc123');

        $this->assertSame('Breathing exercise', $result['title']);
        $this->assertSame('Helpful video', $result['description']);
        $this->assertSame('https://img.example/high.jpg', $result['imageUrl']);
        $this->assertSame('https://www.youtube.com/watch?v=abc123', $result['sourceUrl']);
    }

    public function testFetchByUrlFallsBackToOembedAndHtmlMetadata(): void
    {
        $oembedResponse = $this->createMock(ResponseInterface::class);
        $oembedResponse
            ->method('toArray')
            ->with(false)
            ->willReturn([
                'title' => 'Grounding practice',
                'thumbnail_url' => 'https://img.example/thumb.jpg',
            ]);

        $htmlResponse = $this->createMock(ResponseInterface::class);
        $htmlResponse
            ->method('getContent')
            ->with(false)
            ->willReturn('<meta property="og:description" content="Short grounding routine."><meta property="og:image" content="https://img.example/page.jpg">');

        $httpClient = $this->createMock(HttpClientInterface::class);
        $httpClient
            ->expects($this->exactly(2))
            ->method('request')
            ->willReturnCallback(function (string $method, string $url) use ($oembedResponse, $htmlResponse): ResponseInterface {
                if (str_contains($url, '/oembed')) {
                    return $oembedResponse;
                }

                return $htmlResponse;
            });

        $embedService = $this->createMock(ContentEmbedService::class);
        $embedService->method('extractYoutubeVideoId')->willReturn('xyz789');

        $service = new YouTubeMetadataService($httpClient, $embedService);

        $result = $service->fetchByUrl('https://youtu.be/xyz789');

        $this->assertSame('Grounding practice', $result['title']);
        $this->assertSame('Short grounding routine.', $result['description']);
        $this->assertSame('https://img.example/thumb.jpg', $result['imageUrl']);
        $this->assertSame('xyz789', $result['videoId']);
    }
}
