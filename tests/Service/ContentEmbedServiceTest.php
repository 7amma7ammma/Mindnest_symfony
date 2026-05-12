<?php

namespace App\Tests\Service;

use App\Service\ContentEmbedService;
use PHPUnit\Framework\TestCase;

class ContentEmbedServiceTest extends TestCase
{
    public function testBuildEmbedReturnsEmptySourceDataWhenUrlIsNull(): void
    {
        $service = new ContentEmbedService();

        $result = $service->buildEmbed(null);

        $this->assertSame([
            'iframeUrl' => null,
            'displayHost' => null,
            'provider' => 'source',
            'isYoutube' => false,
        ], $result);
    }

    public function testBuildEmbedReturnsEmptySourceDataWhenUrlIsBlank(): void
    {
        $service = new ContentEmbedService();

        $result = $service->buildEmbed('   ');

        $this->assertSame([
            'iframeUrl' => null,
            'displayHost' => null,
            'provider' => 'source',
            'isYoutube' => false,
        ], $result);
    }

    public function testBuildEmbedCreatesYoutubeEmbedFromWatchUrl(): void
    {
        $service = new ContentEmbedService();

        $result = $service->buildEmbed('https://www.youtube.com/watch?v=abc123_XYZ');

        $this->assertSame('https://www.youtube.com/embed/abc123_XYZ', $result['iframeUrl']);
        $this->assertSame('youtube.com', $result['displayHost']);
        $this->assertSame('youtube', $result['provider']);
        $this->assertTrue($result['isYoutube']);
    }

    public function testBuildEmbedCreatesYoutubeEmbedFromShortUrl(): void
    {
        $service = new ContentEmbedService();

        $result = $service->buildEmbed('https://youtu.be/abc123_XYZ?si=test');

        $this->assertSame('https://www.youtube.com/embed/abc123_XYZ', $result['iframeUrl']);
        $this->assertSame('youtube.com', $result['displayHost']);
        $this->assertSame('youtube', $result['provider']);
        $this->assertTrue($result['isYoutube']);
    }

    public function testBuildEmbedCreatesYoutubeEmbedFromEmbedUrl(): void
    {
        $service = new ContentEmbedService();

        $result = $service->buildEmbed('https://www.youtube.com/embed/abc123_XYZ');

        $this->assertSame('https://www.youtube.com/embed/abc123_XYZ', $result['iframeUrl']);
        $this->assertSame('youtube.com', $result['displayHost']);
        $this->assertSame('youtube', $result['provider']);
        $this->assertTrue($result['isYoutube']);
    }

    public function testBuildEmbedCreatesYoutubeEmbedFromShortsUrl(): void
    {
        $service = new ContentEmbedService();

        $result = $service->buildEmbed('https://www.youtube.com/shorts/abc123_XYZ');

        $this->assertSame('https://www.youtube.com/embed/abc123_XYZ', $result['iframeUrl']);
        $this->assertSame('youtube.com', $result['displayHost']);
        $this->assertSame('youtube', $result['provider']);
        $this->assertTrue($result['isYoutube']);
    }

    public function testBuildEmbedReturnsSourceDataForNonYoutubeUrl(): void
    {
        $service = new ContentEmbedService();

        $result = $service->buildEmbed('https://www.example.com/articles/stress-management');

        $this->assertSame('https://www.example.com/articles/stress-management', $result['iframeUrl']);
        $this->assertSame('example.com', $result['displayHost']);
        $this->assertSame('source', $result['provider']);
        $this->assertFalse($result['isYoutube']);
    }

    public function testBuildEmbedReturnsNullDisplayHostForInvalidUrl(): void
    {
        $service = new ContentEmbedService();

        $result = $service->buildEmbed('not a valid url');

        $this->assertSame('not a valid url', $result['iframeUrl']);
        $this->assertNull($result['displayHost']);
        $this->assertSame('source', $result['provider']);
        $this->assertFalse($result['isYoutube']);
    }

    public function testExtractYoutubeVideoIdReturnsNullForEmptyUrl(): void
    {
        $service = new ContentEmbedService();

        $this->assertNull($service->extractYoutubeVideoId('   '));
    }

    public function testExtractYoutubeVideoIdFromWatchUrl(): void
    {
        $service = new ContentEmbedService();

        $this->assertSame(
            'abc123_XYZ',
            $service->extractYoutubeVideoId('https://www.youtube.com/watch?v=abc123_XYZ&ab_channel=test')
        );
    }

    public function testExtractYoutubeVideoIdFromShortUrl(): void
    {
        $service = new ContentEmbedService();

        $this->assertSame(
            'abc123_XYZ',
            $service->extractYoutubeVideoId('https://youtu.be/abc123_XYZ?si=test')
        );
    }

    public function testExtractYoutubeVideoIdFromEmbedUrl(): void
    {
        $service = new ContentEmbedService();

        $this->assertSame(
            'abc123_XYZ',
            $service->extractYoutubeVideoId('https://youtube.com/embed/abc123_XYZ')
        );
    }

    public function testExtractYoutubeVideoIdFromShortsUrl(): void
    {
        $service = new ContentEmbedService();

        $this->assertSame(
            'abc123_XYZ',
            $service->extractYoutubeVideoId('https://youtube.com/shorts/abc123_XYZ')
        );
    }

    public function testExtractYoutubeVideoIdSanitizesInvalidCharacters(): void
    {
        $service = new ContentEmbedService();

        $this->assertSame(
            'abc123_XYZ',
            $service->extractYoutubeVideoId('https://www.youtube.com/watch?v=abc123_XYZ!!!')
        );
    }

    public function testExtractYoutubeVideoIdReturnsNullForNonYoutubeUrl(): void
    {
        $service = new ContentEmbedService();

        $this->assertNull(
            $service->extractYoutubeVideoId('https://example.com/watch?v=abc123_XYZ')
        );
    }
}