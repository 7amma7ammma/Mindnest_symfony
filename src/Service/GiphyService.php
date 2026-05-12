<?php

namespace App\Service;

use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class GiphyService
{
    public function __construct(
        private HttpClientInterface $httpClient,
        private ParameterBagInterface $params,
    ) {
    }

    /**
     * @return list<array{id:string,url:string,preview:string,title:string}>
     */
    public function search(string $query, int $limit = 12): array
    {
        $apiKeyValue = $this->params->get('giphy_api_key');
        $apiKey = is_scalar($apiKeyValue) ? trim((string) $apiKeyValue) : '';
        if ($apiKey === '') {
            return [];
        }

        $baseUrlValue = $this->params->get('giphy_api_base_url');
        $baseUrl = is_scalar($baseUrlValue) ? rtrim((string) $baseUrlValue, '/') : '';
        if ($baseUrl === '') {
            return [];
        }

        $response = $this->httpClient->request('GET', $baseUrl . '/gifs/search', [
            'query' => [
                'api_key' => $apiKey,
                'q' => $query,
                'limit' => max(1, min(25, $limit)),
                'rating' => 'g',
                'bundle' => 'messaging_non_clips',
            ],
        ]);

        $payload = $response->toArray(false);
        if (!isset($payload['data']) || !is_array($payload['data'])) {
            return [];
        }

        $results = [];
        foreach ($payload['data'] as $gif) {
            if (!is_array($gif)) {
                continue;
            }

            $images = is_array($gif['images'] ?? null) ? $gif['images'] : [];
            $fixedHeight = is_array($images['fixed_height'] ?? null) ? $images['fixed_height'] : [];
            $preview = is_array($images['fixed_height_small_still'] ?? null) ? $images['fixed_height_small_still'] : [];

            $url = (string) ($fixedHeight['url'] ?? '');
            if ($url === '') {
                continue;
            }

            $results[] = [
                'id' => (string) ($gif['id'] ?? ''),
                'url' => $url,
                'preview' => (string) ($preview['url'] ?? $url),
                'title' => (string) ($gif['title'] ?? 'GIF'),
            ];
        }

        return $results;
    }
}
