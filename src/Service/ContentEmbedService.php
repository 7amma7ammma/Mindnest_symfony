<?php

namespace App\Service;

class ContentEmbedService
{
    /**
     * @return array{
     *     iframeUrl:?string,
     *     displayHost:?string,
     *     provider:string,
     *     isYoutube:bool
     * }
     */
    public function buildEmbed(?string $sourceUrl): array
    {
        $url = trim((string) $sourceUrl);
        if ($url === '') {
            return [
                'iframeUrl' => null,
                'displayHost' => null,
                'provider' => 'source',
                'isYoutube' => false,
            ];
        }

        $videoId = $this->extractYoutubeVideoId($url);
        if ($videoId !== null) {
            return [
                'iframeUrl' => 'https://www.youtube.com/embed/' . rawurlencode($videoId),
                'displayHost' => 'youtube.com',
                'provider' => 'youtube',
                'isYoutube' => true,
            ];
        }

        $host = parse_url($url, PHP_URL_HOST);
        $displayHost = is_string($host) && $host !== '' ? preg_replace('~^www\.~', '', strtolower($host)) : null;

        return [
            'iframeUrl' => $url,
            'displayHost' => $displayHost,
            'provider' => 'source',
            'isYoutube' => false,
        ];
    }

    public function extractYoutubeVideoId(string $url): ?string
    {
        $trimmed = trim($url);
        if ($trimmed === '') {
            return null;
        }

        $parts = parse_url($trimmed);
        if (!is_array($parts)) {
            return null;
        }

        $host = strtolower((string) ($parts['host'] ?? ''));
        $path = trim((string) ($parts['path'] ?? ''), '/');

        if ($host === 'youtu.be' && $path !== '') {
            return $this->sanitizeYoutubeId(explode('/', $path)[0]);
        }

        if (str_contains($host, 'youtube.com')) {
            parse_str((string) ($parts['query'] ?? ''), $query);
            if (!empty($query['v']) && is_string($query['v'])) {
                return $this->sanitizeYoutubeId($query['v']);
            }

            if (str_starts_with($path, 'embed/')) {
                return $this->sanitizeYoutubeId(substr($path, 6));
            }

            if (str_starts_with($path, 'shorts/')) {
                return $this->sanitizeYoutubeId(substr($path, 7));
            }
        }

        return null;
    }

    private function sanitizeYoutubeId(string $value): ?string
    {
        $candidate = trim($value);
        if ($candidate === '') {
            return null;
        }

        $candidate = preg_replace('~[^A-Za-z0-9_-]~', '', $candidate);

        return is_string($candidate) && $candidate !== '' ? $candidate : null;
    }
}
