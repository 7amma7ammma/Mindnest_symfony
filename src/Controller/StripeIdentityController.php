<?php

namespace App\Controller;

use App\Entity\User;
use App\Repository\UserRepository;
use App\Service\StripeIdentityService;
use App\Service\UserNotificationService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

class StripeIdentityController extends AbstractController
{
    public function __construct(
        private readonly StripeIdentityService  $stripeIdentity,
        private readonly UserNotificationService $notifier,
        private readonly EntityManagerInterface  $em,
        private readonly UserRepository          $users,
    ) {}

    // ── Route 1: Create session (AJAX POST) ───────────────────────────────────
    // Called by the JS button on the therapist/coach dashboard.
    // Returns { client_secret } to the frontend so stripe.verifyIdentity() works.

    #[Route('/verification/start', name: 'stripe_verification_start', methods: ['POST'])]
    public function start(Request $request): JsonResponse
    {
        $userId = $request->getSession()->get('user_id');
        if (!$userId) {
            return $this->json(['error' => 'Not authenticated.'], 401);
        }

        $user = $this->users->find($userId);
        if (!$user instanceof User || !$user->requiresManualApproval()) {
            return $this->json(['error' => 'Not eligible for identity verification.'], 403);
        }

        // Only allow if still pending
        if (!$user->isVerificationPending()) {
            return $this->json(['error' => 'Verification already processed.'], 400);
        }

        $returnUrl = $this->generateUrl(
            'stripe_verification_return',
            [],
            UrlGeneratorInterface::ABSOLUTE_URL
        );

        $session = $this->stripeIdentity->createSession($user, $returnUrl);

        if ($session === null) {
            return $this->json(['error' => 'Could not start identity verification. Please try again.'], 500);
        }

        return $this->json(['client_secret' => $session['client_secret']]);
    }

    // ── Route 2: Return URL (GET) ─────────────────────────────────────────────
    // Stripe redirects the user here after they complete (or close) the modal.
    // We check the current session status and give feedback — the webhook does
    // the authoritative status update.

    #[Route('/verification/return', name: 'stripe_verification_return', methods: ['GET'])]
    public function return(Request $request): Response
    {
        $userId = $request->getSession()->get('user_id');
        if (!$userId) {
            return $this->redirectToRoute('login');
        }

        $user = $this->users->find($userId);
        if (!$user instanceof User) {
            return $this->redirectToRoute('login');
        }

        $sessionId = $user->getStripeVerificationSessionId();

        if ($sessionId === null) {
            $this->addFlash('error', 'No active verification session found.');
            return $this->redirectToDashboard($user);
        }

        // Poll the session to give immediate feedback (webhook is authoritative)
        $session = $this->stripeIdentity->retrieveSession($sessionId);
        $status  = $session['status'] ?? 'unknown';

        $flashMap = [
            'verified'       => ['success', 'Identity verified! Your account is under final review.'],
            'processing'     => ['info',    'Your documents are being processed. We\'ll email you once done.'],
            'requires_input' => ['warning', 'Additional information is needed. Please try the verification again.'],
            'canceled'       => ['warning', 'Verification was cancelled. You can restart it from your dashboard.'],
        ];

        [$type, $message] = $flashMap[$status] ?? ['info', 'Verification submitted. We\'ll notify you by email.'];
        $this->addFlash($type, $message);

        return $this->redirectToDashboard($user);
    }

    // ── Route 3: Stripe Webhook (POST) ────────────────────────────────────────
    // Stripe calls this asynchronously when the verification result is ready.
    // IMPORTANT: This route must be excluded from CSRF protection in security.yaml.

    #[Route('/stripe/webhook', name: 'stripe_webhook', methods: ['POST'])]
    public function webhook(Request $request): Response
    {
        $payload   = $request->getContent();
        $sigHeader = $request->headers->get('Stripe-Signature', '');

        $event = $this->stripeIdentity->validateWebhookSignature($payload, $sigHeader);

        if ($event === null) {
            return new Response('Invalid signature.', 400);
        }

        $eventType = $event['type'] ?? '';
        $object    = $event['data']['object'] ?? [];
        $sessionId = $object['id'] ?? null;

        if ($sessionId === null) {
            return new Response('Missing session ID.', 400);
        }

        // Resolve user by stripe_verification_session_id
        $user = $this->users->findOneBy(['stripeVerificationSessionId' => $sessionId]);

        if (!$user instanceof User) {
            // Could be a test event or a user already deleted — log and ignore
            return new Response('User not found.', 200);
        }

        match ($eventType) {
            // ✅ Verified — approve the account and email the user
            'identity.verification_session.verified' => $this->handleVerified($user),

            // ❌ Failed / needs more input — mark as rejected
            'identity.verification_session.requires_input' => $this->handleRequiresInput($user, $object),

            // Stripe redacted the session (GDPR etc.) — nothing to do
            'identity.verification_session.redacted' => null,

            default => null,
        };

        return new Response('OK', 200);
    }

    // ── Webhook handlers ──────────────────────────────────────────────────────

    private function handleVerified(User $user): void
    {
        $user
            ->setVerificationStatus(User::VERIFICATION_APPROVED)
            ->setStatus(true)
            ->setVerificationReviewedAt(new \DateTime())
            ->setVerificationReviewNotes('Automatically approved via Stripe Identity verification.');

        $this->em->flush();

        // Send confirmation email
        $this->notifier->sendStripeVerificationApprovedEmail($user);
    }

    /**
     * @param array{
     *     last_error?: array{
     *         reason?: string|null,
     *         code?: string|null
     *     }
     * } $object
     */
    private function handleRequiresInput(User $user, array $object): void
    {
        // Extract the failure reason from Stripe if available
        $lastError = $object['last_error']['reason'] ?? null;
        $code      = $object['last_error']['code']   ?? null;

        $notes = 'Stripe Identity verification failed.';
        if ($code !== null) {
            $notes .= ' Reason code: ' . $code;
        }
        if ($lastError !== null) {
            $notes .= ' — ' . $lastError;
        }

        $user
            ->setVerificationStatus(User::VERIFICATION_REJECTED)
            ->setStatus(false)
            ->setVerificationReviewedAt(new \DateTime())
            ->setVerificationReviewNotes($notes);

        $this->em->flush();

        $this->notifier->sendRejectionNotification($user);
    }

    // ── Helper ────────────────────────────────────────────────────────────────

    private function redirectToDashboard(User $user): Response
    {
        return match ($user->getRole()) {
            'THERAPIST' => $this->redirectToRoute('front_therapist_dashboard'),
            'COACH'     => $this->redirectToRoute('front_coaching_plan_index'),
            default     => $this->redirectToRoute('front_content_index'),
        };
    }
}
