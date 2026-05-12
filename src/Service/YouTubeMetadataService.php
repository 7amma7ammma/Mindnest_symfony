<?php

namespace App\Service;

use Symfony\Contracts\HttpClient\HttpClientInterface;

class YouTubeMetadataService
{
    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly ContentEmbedService $contentEmbedService,
    ) {
    }

    /**
     * @return array{
     *     title:string,
     *     description:string,
     *     imageUrl:string,
     *     sourceUrl:string,
     *     videoId:string
     * }
     */
    public function fetchByUrl(string $url): array
    {
        $videoId = $this->contentEmbedService->extractYoutubeVideoId($url);
        if ($videoId === null) {
            throw new \InvalidArgumentException('The provided link is not a valid YouTube video URL.');
        }

        $apiKey = $this->readEnv('YOUTUBE_API_KEY');
        if ($apiKey !== '') {
            try {
                return $this->fetchFromDataApi($videoId, $apiKey);
            } catch (\Throwable) {
                // Fall back to oEmbed/meta scraping when a configured key is unavailable.
            }
        }

        return $this->fetchFromFallbackSources($videoId);
    }

    /**
     * @return array{
     *     title:string,
     *     description:string,
     *     imageUrl:string,
     *     sourceUrl:string,
     *     videoId:string
     * }
     */
    private function fetchFromDataApi(string $videoId, string $apiKey): array
    {
        $response = $this->httpClient->request('GET', 'https://www.googleapis.com/youtube/v3/videos', [
            'query' => [
                'part' => 'snippet',
                'id' => $videoId,
                'key' => $apiKey,
            ],
        ]);

        $payload = $response->toArray(false);
        $snippet = $payload['items'][0]['snippet'] ?? null;
        if (!is_array($snippet)) {
            throw new \RuntimeException('No YouTube metadata was returned for that video.');
        }

        $thumbnails = $snippet['thumbnails'] ?? [];
        $thumbnail = $thumbnails['maxres']['url']
            ?? $thumbnails['high']['url']
            ?? $thumbnails['medium']['url']
            ?? $thumbnails['default']['url']
            ?? '';

        return [
            'title' => trim((string) ($snippet['title'] ?? '')),
            'description' => trim((string) ($snippet['description'] ?? '')),
            'imageUrl' => trim((string) $thumbnail),
            'sourceUrl' => 'https://www.youtube.com/watch?v=' . rawurlencode($videoId),
            'videoId' => $videoId,
        ];
    }

    /**
     * @return array{
     *     title:string,
     *     description:string,
     *     imageUrl:string,
     *     sourceUrl:string,
     *     videoId:string
     * }
     */
    private function fetchFromFallbackSources(string $videoId): array
    {
        $sourceUrl = 'https://www.youtube.com/watch?v=' . rawurlencode($videoId);

        $oembed = $this->httpClient->request('GET', 'https://www.youtube.com/oembed', [
            'query' => [
                'url' => $sourceUrl,
                'format' => 'json',
            ],
        ])->toArray(false);

        $html = (string) $this->httpClient->request('GET', $sourceUrl)->getContent(false);

        return [
            'title' => trim((string) ($oembed['title'] ?? $this->extractMetaContent($html, 'og:title'))),
            'description' => trim((string) $this->extractMetaContent($html, 'og:description')),
            'imageUrl' => trim((string) ($oembed['thumbnail_url'] ?? $this->extractMetaContent($html, 'og:image'))),
            'sourceUrl' => $sourceUrl,
            'videoId' => $videoId,
        ];
    }

    private function extractMetaContent(string $html, string $property): string
    {
        if ($html === '') {
            return '';
        }

        $pattern = sprintf('~<meta[^>]+(?:property|name)=["\']%s["\'][^>]+content=["\']([^"\']+)["\']~i', preg_quote($property, '~'));
        if (preg_match($pattern, $html, $matches) === 1) {
            return html_entity_decode((string) ($matches[1] ?? ''), ENT_QUOTES | ENT_HTML5);
        }

        return '';
    }

    private function readEnv(string $name, string $default = ''): string
    {
        $value = $_SERVER[$name] ?? $_ENV[$name] ?? getenv($name);

        return is_string($value) && trim($value) !== '' ? trim($value) : $default;
    }
}
