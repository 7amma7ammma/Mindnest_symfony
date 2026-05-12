<?php

namespace App\Service;

use Symfony\Contracts\HttpClient\HttpClientInterface;
use Psr\Log\LoggerInterface;

/**
 * Handles the Google OAuth 2.0 flow without any external bundle.
 *
 * Flow:
 *   1. getAuthorizationUrl()  → redirect user to Google
 *   2. fetchTokens($code)     → exchange code for access_token
 *   3. fetchUserInfo($token)  → get name, email, google_id from Google
 */
class GoogleAuthService
{
    private const AUTH_URL  = 'https://accounts.google.com/o/oauth2/v2/auth';
    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';
    private const INFO_URL  = 'https://www.googleapis.com/oauth2/v3/userinfo';

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly LoggerInterface     $logger,
        private readonly string              $clientId,
        private readonly string              $clientSecret,
        private readonly string              $redirectUri,
    ) {}

    /**
     * Returns the Google OAuth consent screen URL.
     * Store $state in session before redirecting to prevent CSRF.
     */
    public function getAuthorizationUrl(string $state): string
    {
        return self::AUTH_URL . '?' . http_build_query([
            'client_id'     => $this->clientId,
            'redirect_uri'  => $this->redirectUri,
            'response_type' => 'code',
            'scope'         => 'openid email profile',
            'state'         => $state,
            'access_type'   => 'online',
            'prompt'        => 'select_account',
        ]);
    }

    /**
     * Exchanges the authorization code for an access token.
     *
     * @return array{access_token: string, ...}|null
     */
    public function fetchTokens(string $code): ?array
    {
        try {
            $response = $this->httpClient->request('POST', self::TOKEN_URL, [
                'body' => [
                    'code'          => $code,
                    'client_id'     => $this->clientId,
                    'client_secret' => $this->clientSecret,
                    'redirect_uri'  => $this->redirectUri,
                    'grant_type'    => 'authorization_code',
                ],
            ]);

            $data = $response->toArray();

            if (empty($data['access_token'])) {
                $this->logger->error('[GoogleAuth] No access_token in token response.', $data);
                return null;
            }

            return $data;

        } catch (\Throwable $e) {
            $this->logger->error('[GoogleAuth] fetchTokens failed.', ['error' => $e->getMessage()]);
            return null;
        }
    }

    /**
     * Fetches the authenticated user's profile from Google.
     *
     * @return array{sub: string, email: string, name: string, picture: string}|null
     */
    public function fetchUserInfo(string $accessToken): ?array
    {
        try {
            $response = $this->httpClient->request('GET', self::INFO_URL, [
                'headers' => [
                    'Authorization' => 'Bearer ' . $accessToken,
                ],
            ]);

            $data = $response->toArray();

            // Validate required fields
            if (empty($data['sub']) || empty($data['email'])) {
                $this->logger->error('[GoogleAuth] Missing sub or email in userinfo.', $data);
                return null;
            }

            return [
                'sub'     => (string) $data['sub'],        // Google unique ID
                'email'   => strtolower((string) $data['email']),
                'name'    => (string) ($data['name'] ?? $data['email']),
                'picture' => (string) ($data['picture'] ?? ''),
            ];

        } catch (\Throwable $e) {
            $this->logger->error('[GoogleAuth] fetchUserInfo failed.', ['error' => $e->getMessage()]);
            return null;
        }
    }
}