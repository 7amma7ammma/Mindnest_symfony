<?php

namespace App\Service;

use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class CoachingQuoteService
{
    /**
     * @var array<int, array{text: string, author: string}>
     */
    private const FALLBACK_QUOTES = [
        [
            'text' => 'Small steps every day are still steps toward healing.',
            'author' => 'MindNest',
        ],
        [
            'text' => 'You do not have to rush your progress to make it meaningful.',
            'author' => 'MindNest',
        ],
        [
            'text' => 'A steady practice can carry you even on quiet days.',
            'author' => 'MindNest',
        ],
        [
            'text' => 'Taking care of your mind is part of building your strength.',
            'author' => 'MindNest',
        ],
    ];

    public function __construct(private readonly HttpClientInterface $httpClient)
    {
    }

    /**
     * @return array{text: string, author: string}
     */
    public function getDailyQuote(): array
    {
        try {
            $response = $this->httpClient->request('GET', 'https://zenquotes.io/api/random', [
                'timeout' => 4,
            ]);

            $payload = $response->toArray(false);

            if (isset($payload[0]) && is_array($payload[0])) {
                $text = trim((string) ($payload[0]['q'] ?? ''));
                $author = trim((string) ($payload[0]['a'] ?? 'Unknown'));

                if ($text !== '') {
                    return [
                        'text' => $text,
                        'author' => $author !== '' ? $author : 'Unknown',
                    ];
                }
            }
        } catch (\Throwable) {
            // Fall back to a local quote when the API is unavailable.
        }

        return self::FALLBACK_QUOTES[array_rand(self::FALLBACK_QUOTES)];
    }
}
