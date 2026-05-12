<?php

namespace App\MessageHandler;

use App\Entity\TherapySession;
use App\Message\AutomateSessionStatusMessage;
use App\Repository\TherapySessionRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * AI-Driven Session Status Automation Handler
 * ============================================
 *
 * Rule 1 — Call started → Completed
 *   When the therapist or patient joins the Jitsi room, this handler is
 *   invoked with callStarted=true. If the session is still "Scheduled",
 *   it transitions to "Completed" immediately.
 *
 * Rule 2 — No call + window expired → Cancelled
 *   The AutoCancelMissedSessionsCommand dispatches messages with
 *   callStarted=false for every Scheduled session whose time window has
 *   fully passed without a call being recorded. This handler marks them
 *   "Cancelled" with the reason "no_show".
 *
 * Timezone note:
 *   All datetime comparisons use UTC internally (matching how MySQL stores
 *   datetimes on this server). Tunisia is UTC+1 — the UI displays local
 *   times, but storage and logic stay in UTC.
 */
#[AsMessageHandler]
final class SessionStatusAutomationHandler
{
    public function __construct(
        private readonly TherapySessionRepository $sessionRepository,
        private readonly EntityManagerInterface   $entityManager,
        private readonly LoggerInterface          $logger,
    ) {}

    public function __invoke(AutomateSessionStatusMessage $message): void
    {
        $session = $this->sessionRepository->find($message->sessionId);

        if ($session === null) {
            $this->logger->warning(
                '[SessionAutomation] Session {id} not found — skipping.',
                ['id' => $message->sessionId]
            );
            return;
        }

        // Only act on sessions that are still Scheduled.
        // Completed / Cancelled sessions are never touched.
        if ($session->getSessionStatus() !== 'Scheduled') {
            $this->logger->info(
                '[SessionAutomation] Session {id} is already {status} — no action taken.',
                ['id' => $message->sessionId, 'status' => $session->getSessionStatus()]
            );
            return;
        }

        if ($message->callStarted) {
            $this->handleCallStarted($session);
        } else {
            $this->handleMissedSession($session);
        }

        $this->entityManager->flush();
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Rule 1: Call was started → mark Completed
    // ─────────────────────────────────────────────────────────────────────────

    private function handleCallStarted(TherapySession $session): void
    {
        $session->setSessionStatus('Completed');

        $this->logger->info(
            '[SessionAutomation] Session {id} → Completed (call started at {time}).',
            [
                'id'   => $session->getId(),
                'time' => $session->getCallStartedAt()?->format('Y-m-d H:i:s') . ' UTC',
            ]
        );
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Rule 2: No call + window expired → mark Cancelled
    // ─────────────────────────────────────────────────────────────────────────

    private function handleMissedSession(TherapySession $session): void
    {
        // Safety guard: do not cancel a session whose window has not yet passed.
        // (The command should never dispatch these, but we double-check here.)
        if (!$session->isWindowExpired()) {
            $this->logger->info(
                '[SessionAutomation] Session {id} window has not expired yet — skipping auto-cancel.',
                ['id' => $session->getId()]
            );
            return;
        }

        $session->setSessionStatus('Missed');
        $session->setCancelReason('no_show');
        $session->setCancelReasonCustom('Automatically missed: the session window ended without both participants joining.');

        $this->logger->info(
            '[SessionAutomation] Session {id} → Cancelled (no call, window expired at {end}).',
            [
                'id'  => $session->getId(),
                'end' => $session->getSessionDate()?->format('Y-m-d H:i:s') . ' UTC',
            ]
        );
    }
}
