<?php

namespace App\Service;

use App\Entity\TherapySession;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Sends push notifications via ntfy.sh (free, no account needed).
 *
 * Topics:
 *   mindbridge-notifications-patient-{userId}
 *   mindbridge-notifications-therapist-{userId}
 *
 * Subscribe on phone:
 *   1. Install the free "ntfy" app (Android / iOS)
 *   2. Tap "+" → enter topic name only (e.g. mindbridge-notifications-patient-5)
 *   3. Done — you will receive push notifications instantly
 */
class PushNotificationService
{
    private const NTFY_BASE  = 'https://ntfy.sh';
    private const TOPIC_BASE = 'mindbridge-notifications';

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly LoggerInterface     $logger,
        private readonly bool $enabled = false,
    ) {}

    // ── Public helpers ───────────────────────────────────────────────────────

    /**
     * @param list<string> $tags
     */
    public function notifyPatient(int $patientId, string $title, string $body, string $priority = 'default', array $tags = []): void
    {
        $this->publish(self::TOPIC_BASE . '-patient-' . $patientId, $title, $body, $priority, $tags);
    }

    /**
     * @param list<string> $tags
     */
    public function notifyTherapist(int $therapistId, string $title, string $body, string $priority = 'default', array $tags = []): void
    {
        $this->publish(self::TOPIC_BASE . '-therapist-' . $therapistId, $title, $body, $priority, $tags);
    }

    // ── Domain events ────────────────────────────────────────────────────────

    public function sendSessionReminder(TherapySession $session): void
    {
        $patientId     = $session->getPatient()?->getId();
        $therapistName = $session->getPsychologist()?->getName() ?? 'your therapist';
        $time          = $session->getSessionDate()?->format('H:i') ?? '';

        if ($patientId === null) return;

        $this->notifyPatient($patientId,
            '⏰ Session in 30 minutes',
            sprintf('Your session with %s starts at %s. Get ready!', $therapistName, $time),
            priority: 'high', tags: ['bell', 'calendar'],
        );
    }

    public function sendSessionBooked(TherapySession $session): void
    {
        $patientId     = $session->getPatient()?->getId();
        $therapistId   = $session->getPsychologist()?->getId();
        $patientName   = $session->getPatient()?->getName() ?? 'A patient';
        $therapistName = $session->getPsychologist()?->getName() ?? 'your therapist';
        $date          = $session->getSessionDate()?->format('d M Y H:i') ?? 'TBD';

        if ($patientId !== null) {
            $this->notifyPatient($patientId,
                '✅ Session Booked',
                sprintf('Your session with %s is confirmed for %s.', $therapistName, $date),
                tags: ['white_check_mark', 'calendar'],
            );
        }
        if ($therapistId !== null) {
            $this->notifyTherapist($therapistId,
                '📋 New Session Booked',
                sprintf('%s booked a session with you on %s.', $patientName, $date),
                tags: ['memo', 'calendar'],
            );
        }
    }

    public function sendRescheduleNotification(TherapySession $session, \DateTimeInterface $originalDate): void
    {
        $patientId     = $session->getPatient()?->getId();
        $therapistId   = $session->getPsychologist()?->getId();
        $patientName   = $session->getPatient()?->getName() ?? 'Patient';
        $therapistName = $session->getPsychologist()?->getName() ?? 'Therapist';
        $newDate       = $session->getSessionDate()?->format('d M Y H:i') ?? 'TBD';
        $oldDate       = $originalDate->format('d M Y H:i');

        if ($patientId !== null) {
            $this->notifyPatient($patientId, '📅 Session Rescheduled',
                sprintf('Your session with %s moved from %s to %s.', $therapistName, $oldDate, $newDate),
                priority: 'high', tags: ['calendar', 'arrows_counterclockwise'],
            );
        }
        if ($therapistId !== null) {
            $this->notifyTherapist($therapistId, '📅 Session Rescheduled',
                sprintf('%s rescheduled from %s to %s.', $patientName, $oldDate, $newDate),
                priority: 'high', tags: ['calendar', 'arrows_counterclockwise'],
            );
        }
    }

    public function sendCancellationNotification(TherapySession $session): void
    {
        $patientId     = $session->getPatient()?->getId();
        $therapistId   = $session->getPsychologist()?->getId();
        $patientName   = $session->getPatient()?->getName() ?? 'Patient';
        $therapistName = $session->getPsychologist()?->getName() ?? 'Therapist';
        $date          = $session->getSessionDate()?->format('d M Y H:i') ?? 'TBD';
        $reason        = $session->getDisplayCancelReason() ?? 'Not specified';

        if ($patientId !== null) {
            $this->notifyPatient($patientId, '❌ Session Cancelled',
                sprintf('Your session with %s on %s was cancelled. Reason: %s.', $therapistName, $date, $reason),
                tags: ['x', 'calendar'],
            );
        }
        if ($therapistId !== null) {
            $this->notifyTherapist($therapistId, '❌ Session Cancelled',
                sprintf('%s cancelled their session on %s. Reason: %s.', $patientName, $date, $reason),
                tags: ['x', 'calendar'],
            );
        }
    }

    public function sendAutoCancelledNotification(TherapySession $session): void
    {
        $patientId     = $session->getPatient()?->getId();
        $therapistId   = $session->getPsychologist()?->getId();
        $therapistName = $session->getPsychologist()?->getName() ?? 'your therapist';
        $patientName   = $session->getPatient()?->getName() ?? 'Patient';
        $date          = $session->getSessionDate()?->format('d M Y H:i') ?? 'TBD';

        if ($patientId !== null) {
            $this->notifyPatient($patientId, '⚠️ Session Missed',
                sprintf(
                    'Your session with %s on %s was automatically cancelled — no call was started. You can reschedule from your dashboard.',
                    $therapistName, $date
                ),
                priority: 'high', tags: ['warning', 'calendar'],
            );
        }
        if ($therapistId !== null) {
            $this->notifyTherapist($therapistId, '⚠️ Session Missed',
                sprintf('%s did not start their session on %s — automatically cancelled.', $patientName, $date),
                tags: ['warning', 'calendar'],
            );
        }
    }

    public function sendSessionCompletedNotification(TherapySession $session): void
    {
        $patientId     = $session->getPatient()?->getId();
        $therapistName = $session->getPsychologist()?->getName() ?? 'your therapist';

        if ($patientId !== null) {
            $this->notifyPatient($patientId, '🎉 Session Completed',
                sprintf('Your session with %s is now completed. Don\'t forget to leave feedback!', $therapistName),
                tags: ['tada', 'white_check_mark'],
            );
        }
    }

    // ── Internal ─────────────────────────────────────────────────────────────

    /**
     * @param list<string> $tags
     */
    private function publish(string $topic, string $title, string $body, string $priority = 'default', array $tags = []): void
    {
        if (!$this->enabled) {
            $this->logger->info(sprintf('[ntfy] Skipped because push notifications are disabled: %s', $title));
            return;
        }

        try {
            $response = $this->httpClient->request('POST', self::NTFY_BASE . '/' . $topic, [
                'headers' => [
                    'Title'        => $title,
                    'Priority'     => $priority,
                    'Tags'         => implode(',', $tags),
                    'Content-Type' => 'text/plain; charset=utf-8',
                ],
                'body'        => $body,
                'timeout'     => 1,
                'max_duration'=> 2,
            ]);

            // Must consume response to actually send (Symfony HTTP client is lazy).
            // Wrapped in its own try/catch so a timeout here never kills the main flow.
            try {
                $statusCode = $response->getStatusCode();
                if ($statusCode >= 200 && $statusCode < 300) {
                    $this->logger->info(sprintf('[ntfy] ✓ Sent to %s: %s', $topic, $title));
                } else {
                    $this->logger->warning(sprintf('[ntfy] HTTP %d for topic %s', $statusCode, $topic));
                }
            } catch (\Throwable) {
                // Timeout or network error reading response — log and move on
                $this->logger->warning(sprintf('[ntfy] Timeout/network error for topic %s — skipping', $topic));
            }
        } catch (\Throwable $e) {
            $this->logger->error('[ntfy] Failed: ' . $e->getMessage());
        }
    }
}
