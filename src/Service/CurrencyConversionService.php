<?php

namespace App\Service;

use Psr\Log\LoggerInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Converts amounts between currencies using the ExchangeRate-API v6.
 * API key: stored in EXCHANGERATE_API_KEY env variable.
 * Docs: https://www.exchangerate-api.com/docs/pair-conversion-requests
 */
class CurrencyConversionService
{
    private const BASE_URL = 'https://v6.exchangerate-api.com/v6';
    private const FALLBACK_RATES = [
        'TND_USD' => 0.32,
        'TND_EUR' => 0.29,
        'TND_GBP' => 0.25,
    ];

    /** In-memory cache to avoid hitting the API on every request.
     * @var array<string, float>
     */
    private array $rateCache = [];

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly LoggerInterface $logger,
        private readonly string $apiKey,
    ) {}

    /**
     * Returns the exchange rate from $from to $to.
     * Example: getRate('TND', 'USD') → 0.3192
     *
     * @throws \RuntimeException on API failure
     */
    public function getRate(string $from, string $to): float
    {
        $from = strtoupper($from);
        $to = strtoupper($to);
        $cacheKey = "{$from}_{$to}";

        if (isset($this->rateCache[$cacheKey])) {
            return $this->rateCache[$cacheKey];
        }

        if (trim($this->apiKey) === '') {
            if (isset(self::FALLBACK_RATES[$cacheKey])) {
                $this->logger->info(sprintf('CurrencyConversionService: using fallback rate for %s because EXCHANGERATE_API_KEY is empty', $cacheKey));
                return $this->rateCache[$cacheKey] = self::FALLBACK_RATES[$cacheKey];
            }

            throw new \RuntimeException(sprintf('No ExchangeRate API key or fallback rate configured for %s.', $cacheKey));
        }

        try {
            $response = $this->httpClient->request(
                'GET',
                sprintf('%s/%s/pair/%s/%s', self::BASE_URL, $this->apiKey, $from, $to),
                [
                    'timeout' => 2,
                    'max_duration' => 3,
                ],
            );

            $data = $response->toArray();

            if (($data['result'] ?? '') !== 'success') {
                throw new \RuntimeException(
                    'ExchangeRate-API error: ' . ($data['error-type'] ?? 'unknown')
                );
            }

            $rate = (float) $data['conversion_rate'];
            $this->rateCache[$cacheKey] = $rate;

            return $rate;
        } catch (\Throwable $e) {
            $this->logger->error('CurrencyConversionService: ' . $e->getMessage());
            throw $e;
        }
    }

    /**
     * Converts an amount from one currency to another.
     * Falls back to a hardcoded TND→USD approximation if the API fails.
     *
     * @throws \RuntimeException if conversion fails and no fallback is available
     */
    public function convert(float $amount, string $from, string $to): float
    {
        if ($from === $to) {
            return $amount;
        }

        try {
            $rate = $this->getRate($from, $to);
            return round($amount * $rate, 2);
        } catch (\Throwable $e) {
            // Graceful fallback for the most common case in this app (TND → USD)
            $fallbackKey = sprintf('%s_%s', strtoupper($from), strtoupper($to));
            if (isset(self::FALLBACK_RATES[$fallbackKey])) {
                $this->logger->warning(sprintf('CurrencyConversionService: using fallback rate for %s', $fallbackKey));
                return round($amount * self::FALLBACK_RATES[$fallbackKey], 2);
            }
            throw $e;
        }
    }

    /**
     * @param string[] $targets
     * @return array<string, float>
     */
    public function convertBundle(float $amount, string $from, array $targets): array
    {
        $conversions = [];

        foreach ($targets as $target) {
            try {
                $conversions[strtoupper($target)] = $this->convert($amount, $from, $target);
            } catch (\Throwable) {
                continue;
            }
        }

        return $conversions;
    }

    /**
     * Returns a formatted string showing the price in TND with a converted equivalent.
     * Example: "80 TND (≈ $25.57 USD)"
     */
    public function formatWithConversion(float $amount, string $from, string $to, string $toSymbol = '$'): string
    {
        try {
            $converted = $this->convert($amount, $from, $to);
            return sprintf('%s %s (≈ %s%.2f %s)', number_format($amount, 2), $from, $toSymbol, $converted, $to);
        } catch (\Throwable) {
            return sprintf('%s %s', number_format($amount, 2), $from);
        }
    }
}
