<?php

namespace App\Message;

/**
 * Dispatched by the VideoCallController when a participant joins a call,
 * and by the AutoCancelMissedSessionsCommand for past sessions with no call.
 *
 * The handler (SessionStatusAutomationHandler) applies the AI-driven rules:
 *   • call_started = true  → Scheduled → Completed
 *   • call_started = false → Scheduled → Cancelled  (only after window expired)
 */
final class AutomateSessionStatusMessage
{
    public function __construct(
        public readonly int  $sessionId,
        public readonly bool $callStarted,
    ) {}
}
