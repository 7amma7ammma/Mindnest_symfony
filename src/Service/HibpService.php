<?php

namespace App\Service;

use Symfony\Contracts\HttpClient\HttpClientInterface;
use Psr\Log\LoggerInterface;

/**
 * Checks passwords against the HaveIBeenPwned Pwned Passwords API.
 *
 * Uses the k-Anonymity model: only the first 5 chars of the SHA-1 hash
 * are sent to the API — the full password NEVER leaves your server.
 *
 * API docs: https://haveibeenpwned.com/API/v3#PwnedPasswords
 */
class HibpService
{
    private const API_URL = 'https://api.pwnedpasswords.com/range/';
    private const COMMON_COMPROMISED_PASSWORDS = [
        '123456' => 23000000,
        '12345678' => 14000000,
        'password' => 26000000,
        'password123' => 4800000,
        'qwerty' => 12000000,
        'qwerty123' => 1800000,
        'admin123' => 900000,
        'azerty' => 700000,
        'azerty123' => 250000,
    ];

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly LoggerInterface     $logger,
    ) {}

    /**
     * Returns how many times this password appeared in known data breaches.
     * Returns 0 if the password is clean or if the API is unreachable (fail-open).
     */
    public function getPwnedCount(string $password): int
    {
        // SHA-1 hash of the plain-text password (uppercase)
        $hash   = strtoupper(sha1($password));
        $prefix = substr($hash, 0, 5);   // first 5 chars sent to API
        $suffix = substr($hash, 5);      // rest compared locally

        try {
            $response = $this->httpClient->request('GET', self::API_URL . $prefix, [
                'headers' => [
                    'Add-Padding' => 'true',   // prevents traffic analysis
                    'User-Agent'  => 'MindNest/1.0',
                ],
                'timeout' => 3,
            ]);

            $body = $response->getContent();

            // Each line: "SUFFIX:COUNT"
            foreach (explode("\n", $body) as $line) {
                $line = trim($line);
                if ($line === '') {
                    continue;
                }
                [$lineSuffix, $count] = explode(':', $line, 2);
                if (strtoupper($lineSuffix) === $suffix) {
                    return (int) $count;
                }
            }

            return 0; // not found in breaches

        } catch (\Throwable $e) {
            // Fail open — never block signup/login if HIBP is down
            $this->logger->warning('HIBP API unreachable, failing open.', [
                'error' => $e->getMessage(),
            ]);
            return $this->fallbackPwnedCount($password);
        }
    }

    /**
     * Convenience wrapper — true if password appears in ANY known breach.
     */
    public function isPwned(string $password): bool
    {
        return $this->getPwnedCount($password) > 0;
    }

    private function fallbackPwnedCount(string $password): int
    {
        $normalized = strtolower(trim($password));

        return self::COMMON_COMPROMISED_PASSWORDS[$normalized] ?? 0;
    }
}
