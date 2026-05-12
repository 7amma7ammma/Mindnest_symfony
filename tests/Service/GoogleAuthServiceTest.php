<?php

namespace App\Tests\Service;

use App\Service\GoogleAuthService;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

class GoogleAuthServiceTest extends TestCase
{
    public function testGetAuthorizationUrlContainsExpectedParameters(): void
    {
        $service = new GoogleAuthService(
            $this->createMock(HttpClientInterface::class),
            $this->createMock(LoggerInterface::class),
            'client-id',
            'client-secret',
            'https://app.example/callback'
        );

        $url = $service->getAuthorizationUrl('state-123');

        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        $this->assertStringStartsWith('https://accounts.google.com/o/oauth2/v2/auth?', $url);
        $this->assertSame('client-id', $query['client_id']);
        $this->assertSame('https://app.example/callback', $query['redirect_uri']);
        $this->assertSame('state-123', $query['state']);
        $this->assertSame('openid email profile', $query['scope']);
    }

    public function testFetchTokensReturnsNullWhenAccessTokenIsMissing(): void
    {
        $response = $this->createMock(ResponseInterface::class);
        $response->method('toArray')->willReturn(['refresh_token' => 'abc']);

        $httpClient = $this->createMock(HttpClientInterface::class);
        $httpClient->method('request')->willReturn($response);

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('error');

        $service = new GoogleAuthService(
            $httpClient,
            $logger,
            'client-id',
            'client-secret',
            'https://app.example/callback'
        );

        $this->assertNull($service->fetchTokens('code-123'));
    }

    public function testFetchUserInfoNormalizesEmailAndUsesEmailAsFallbackName(): void
    {
        $response = $this->createMock(ResponseInterface::class);
        $response->method('toArray')->willReturn([
            'sub' => 'google-user-1',
            'email' => 'USER@EXAMPLE.COM',
        ]);

        $httpClient = $this->createMock(HttpClientInterface::class);
        $httpClient->method('request')->willReturn($response);

        $service = new GoogleAuthService(
            $httpClient,
            $this->createMock(LoggerInterface::class),
            'client-id',
            'client-secret',
            'https://app.example/callback'
        );

        $result = $service->fetchUserInfo('access-token');

        $this->assertSame([
            'sub' => 'google-user-1',
            'email' => 'user@example.com',
            'name' => 'USER@EXAMPLE.COM',
            'picture' => '',
        ], $result);
    }
}
