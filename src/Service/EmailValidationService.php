<?php

namespace App\Service;

use Psr\Log\LoggerInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class EmailValidationService
{
    private const API_URL = 'https://emailreputation.abstractapi.com/v1/';
    private const DISPOSABLE_DOMAINS = [
        'mailinator.com',
        '10minutemail.com',
        'temp-mail.org',
        'guerrillamail.com',
        'yopmail.com',
        'sharklasers.com',
    ];

    public function __construct(
        private HttpClientInterface $httpClient,
        private LoggerInterface $logger,
        private string $apiKey
    ) {}

    /**
     * @return array{valid: bool, disposable: bool, mx_found: bool, high_risk: bool, typo: string, raw?: array<string, mixed>}
     */
    public function validate(string $email): array
    {
        $email = trim(strtolower($email));

        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return [
                'valid' => false,
                'disposable' => false,
                'mx_found' => false,
                'high_risk' => false,
                'typo' => '',
            ];
        }

        if ($this->apiKey === '') {
            return $this->localValidation($email);
        }

        try {
            $response = $this->httpClient->request('GET', self::API_URL, [
                'query' => [
                    'api_key' => $this->apiKey,
                    'email' => $email,
                ],
            ]);

            $data = $response->toArray(false);

            if (isset($data['error'])) {
                $this->logger->error('AbstractAPI error: ' . ($data['error']['message'] ?? 'unknown'));
                return $this->localValidation($email);
            }

            $deliverability = $data['email_deliverability'] ?? [];
            $quality = $data['email_quality'] ?? [];
            $risk = $data['email_risk'] ?? [];

            $status = $deliverability['status'] ?? '';
            $isFormatOk = $deliverability['is_format_valid'] ?? false;
            $isMxValid = $deliverability['is_mx_valid'] ?? false;
            $isDisposable = $quality['is_disposable'] ?? false;
            $isHighRisk = ($risk['address_risk_status'] ?? '') === 'high';

            return [
                'valid' => $status === 'deliverable' && $isFormatOk && $isMxValid && !$isDisposable,
                'disposable' => $isDisposable,
                'mx_found' => $isMxValid,
                'high_risk' => $isHighRisk,
                'typo' => '',
                'raw' => $data,
            ];
        } catch (\Throwable $e) {
            $this->logger->warning('AbstractAPI network failure: ' . $e->getMessage());
            return $this->localValidation($email);
        }
    }

    /**
     * @return array{valid: bool, disposable: bool, mx_found: bool, high_risk: bool, typo: string}
     */
    private function localValidation(string $email): array
    {
        $domain = substr(strrchr($email, '@') ?: '', 1);
        $mxFound = $domain !== '' && ($this->hasDnsRecord($domain, 'MX') || $this->hasDnsRecord($domain, 'A'));
        $isDisposable = in_array($domain, self::DISPOSABLE_DOMAINS, true);

        return [
            'valid' => $mxFound && !$isDisposable,
            'disposable' => $isDisposable,
            'mx_found' => $mxFound,
            'high_risk' => false,
            'typo' => '',
        ];
    }

    private function hasDnsRecord(string $host, string $type): bool
    {
        try {
            return checkdnsrr($host, $type);
        } catch (\Throwable) {
            return false;
        }
    }
}
