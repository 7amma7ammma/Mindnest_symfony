<?php

namespace App\Service {
    class EmailValidationServiceTestHooks
    {
        /** @var array<string, bool> */
        public static array $dnsRecords = [];

        public static function reset(): void
        {
            self::$dnsRecords = [];
        }
    }

    function checkdnsrr(string $host, string $type): bool
    {
        $key = strtolower($host) . '|' . strtoupper($type);

        return EmailValidationServiceTestHooks::$dnsRecords[$key] ?? false;
    }
}

namespace App\Tests\Service {
    use App\Service\EmailValidationService;
    use App\Service\EmailValidationServiceTestHooks;
    use PHPUnit\Framework\TestCase;
    use Psr\Log\LoggerInterface;
    use Symfony\Contracts\HttpClient\HttpClientInterface;
    use Symfony\Contracts\HttpClient\ResponseInterface;

    class EmailValidationServiceTest extends TestCase
    {
        protected function setUp(): void
        {
            EmailValidationServiceTestHooks::reset();
        }

        public function testValidateRejectsInvalidEmailImmediately(): void
        {
            $service = new EmailValidationService(
                $this->createMock(HttpClientInterface::class),
                $this->createMock(LoggerInterface::class),
                ''
            );

            $result = $service->validate('not-an-email');

            $this->assertSame([
                'valid' => false,
                'disposable' => false,
                'mx_found' => false,
                'high_risk' => false,
                'typo' => '',
            ], $result);
        }

        public function testValidateUsesLocalValidationWhenApiKeyIsMissing(): void
        {
            EmailValidationServiceTestHooks::$dnsRecords['example.com|MX'] = true;
            EmailValidationServiceTestHooks::$dnsRecords['mailinator.com|MX'] = true;

            $service = new EmailValidationService(
                $this->createMock(HttpClientInterface::class),
                $this->createMock(LoggerInterface::class),
                ''
            );

            $valid = $service->validate('user@example.com');
            $disposable = $service->validate('temp@mailinator.com');

            $this->assertTrue($valid['valid']);
            $this->assertTrue($valid['mx_found']);
            $this->assertFalse($valid['disposable']);

            $this->assertFalse($disposable['valid']);
            $this->assertTrue($disposable['mx_found']);
            $this->assertTrue($disposable['disposable']);
        }

        public function testValidateUsesApiPayloadWhenConfigured(): void
        {
            $response = $this->createMock(ResponseInterface::class);
            $response
                ->method('toArray')
                ->with(false)
                ->willReturn([
                    'email_deliverability' => [
                        'status' => 'deliverable',
                        'is_format_valid' => true,
                        'is_mx_valid' => true,
                    ],
                    'email_quality' => [
                        'is_disposable' => false,
                    ],
                    'email_risk' => [
                        'address_risk_status' => 'high',
                    ],
                ]);

            $httpClient = $this->createMock(HttpClientInterface::class);
            $httpClient
                ->expects($this->once())
                ->method('request')
                ->with(
                    'GET',
                    $this->stringContains('abstractapi.com'),
                    $this->callback(fn (array $options): bool => $options['query']['email'] === 'person@example.com')
                )
                ->willReturn($response);

            $service = new EmailValidationService(
                $httpClient,
                $this->createMock(LoggerInterface::class),
                'api-key'
            );

            $result = $service->validate('person@example.com');

            $this->assertTrue($result['valid']);
            $this->assertTrue($result['mx_found']);
            $this->assertTrue($result['high_risk']);
            $this->assertArrayHasKey('raw', $result);
        }
    }
}
