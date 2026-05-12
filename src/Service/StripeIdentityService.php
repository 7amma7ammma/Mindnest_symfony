<?php

namespace App\Service;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Wraps the Stripe Identity API using raw HTTP calls (no SDK needed).
 *
 * Stripe Identity flow:
 *   1. Backend creates a VerificationSession  → returns { id, client_secret }
 *   2. Frontend loads stripe.js and calls stripe.verifyIdentity(client_secret)
 *   3. User completes the document capture in Stripe's modal
 *   4. Stripe redirects to /verification/return
 *   5. Stripe sends a webhook → identity.verification_session.verified / requires_input
 */
class StripeIdentityService
{
    private const STRIPE_API  = 'https://api.stripe.com/v1';
    private const SESSION_URL = self::STRIPE_API . '/identity/verification_sessions';

    public function __construct(
        private readonly HttpClientInterface    $httpClient,
        private readonly EntityManagerInterface $em,
        private readonly LoggerInterface        $logger,
        private readonly string                 $stripeSecretKey,
        private readonly string                 $stripeWebhookSecret,
    ) {}

    // ── 1. Create a VerificationSession ──────────────────────────────────────

    /**
     * Creates a Stripe Identity VerificationSession for the given user.
     * Stores the session ID on the user so the webhook can look them up later.
     *
     * @return array{id: string, client_secret: string}|null
     */
    public function createSession(User $user, string $returnUrl): ?array
    {
        try {
            $response = $this->httpClient->request('POST', self::SESSION_URL, [
                'auth_basic' => [$this->stripeSecretKey, ''],
                'body'       => [
                    'type'                           => 'document',
                    'options[document][require_live_capture]' => 'true',
                    'options[document][require_matching_selfie]' => 'true',
                    'return_url'                     => $returnUrl,
                    'metadata[user_id]'              => (string) $user->getId(),
                    'metadata[user_email]'           => $user->getEmail(),
                ],
            ]);

            $data = $response->toArray();

            // Persist the session ID so the webhook can resolve the user
            $user->setStripeVerificationSessionId($data['id']);
            $this->em->flush();

            return [
                'id'            => $data['id'],
                'client_secret' => $data['client_secret'],
            ];
        } catch (\Throwable $e) {
            $this->logger->error('Stripe Identity: failed to create session.', [
                'user_id' => $user->getId(),
                'error'   => $e->getMessage(),
            ]);

            return null;
        }
    }

    // ── 2. Retrieve a VerificationSession ────────────────────────────────────

    /**
     * @return array<string, mixed>|null
     */
    public function retrieveSession(string $sessionId): ?array
    {
        try {
            $response = $this->httpClient->request(
                'GET',
                self::SESSION_URL . '/' . $sessionId,
                ['auth_basic' => [$this->stripeSecretKey, '']]
            );

            return $response->toArray();
        } catch (\Throwable $e) {
            $this->logger->error('Stripe Identity: failed to retrieve session.', [
                'session_id' => $sessionId,
                'error'      => $e->getMessage(),
            ]);

            return null;
        }
    }

    // ── 3. Validate webhook signature ────────────────────────────────────────

    /**
     * Verifies the Stripe-Signature header using the webhook secret.
     * Returns the parsed event array on success, null on failure.
     *
     * @return array<string, mixed>|null
     */
    public function validateWebhookSignature(string $payload, string $sigHeader): ?array
    {
        // Stripe signs with HMAC-SHA256 using timestamp + payload
        // Header format: t=<timestamp>,v1=<sig1>,v1=<sig2>,...
        $parts = [];
        foreach (explode(',', $sigHeader) as $part) {
            [$k, $v]    = explode('=', $part, 2);
            $parts[$k][] = $v;
        }

        if (empty($parts['t']) || empty($parts['v1'])) {
            return null;
        }

        $timestamp      = $parts['t'][0];
        $signedPayload  = $timestamp . '.' . $payload;
        $expectedSig    = hash_hmac('sha256', $signedPayload, $this->stripeWebhookSecret);

        // Constant-time comparison against all v1 signatures
        $valid = false;
        foreach ($parts['v1'] as $sig) {
            if (hash_equals($expectedSig, $sig)) {
                $valid = true;
                break;
            }
        }

        // Reject events older than 5 minutes (replay protection)
        if (!$valid || (time() - (int) $timestamp) > 300) {
            return null;
        }

        return json_decode($payload, true);
    }
}
