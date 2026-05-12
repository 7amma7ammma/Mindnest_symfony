<?php

namespace App\Service;

use App\Entity\SessionFeedback;
use App\Entity\TherapySession;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

class SessionExperienceService
{
    private const SESSION_TIMEZONE = 'Africa/Tunis';

    public function __construct(
        private readonly UrlGeneratorInterface $urlGenerator,
    ) {}

    /**
     * @param TherapySession[] $sessions
     * @return array<string, mixed>
     */
    public function buildSearchPayload(array $sessions, string $scope, string $query = ''): array
    {
        $normalized = array_map(
            fn (TherapySession $session): array => $this->normalizeSession($session, $scope),
            $sessions
        );

        $statusCounts = [
            'Scheduled' => 0,
            'Completed' => 0,
            'Cancelled' => 0,
            'Missed' => 0,
        ];

        foreach ($sessions as $session) {
            $status = $session->getSessionStatus();
            if (array_key_exists($status, $statusCounts)) {
                ++$statusCounts[$status];
            }
        }

        return [
            'summary' => [
                'total' => count($sessions),
                'scheduled' => $statusCounts['Scheduled'],
                'completed' => $statusCounts['Completed'],
                'cancelled' => $statusCounts['Cancelled'],
                'missed' => $statusCounts['Missed'],
                'query' => $query,
            ],
            'results' => $normalized,
            'suggestions' => $this->buildSmartSuggestions($sessions, $scope, $query),
        ];
    }

    /**
     * @param TherapySession[] $sessions
     * @return array<int, array<string, mixed>>
     */
    public function buildCalendarEvents(array $sessions, string $scope): array
    {
        return array_map(function (TherapySession $session) use ($scope): array {
            $start = $this->dateInSessionTimezone($session->getSessionDate());
            if ($start === null) {
                return [];
            }

            $end = $start->modify(sprintf('+%d minutes', $session->getDurationMinutes()));

            $latestFeedback = $session->getLatestFeedback();

            return [
                'id' => (string) $session->getId(),
                'title' => $this->buildCalendarTitle($session, $scope),
                'start' => $start->format('Y-m-d\TH:i:s'),
                'end' => $end->format('Y-m-d\TH:i:s'),
                'backgroundColor' => $this->getStatusColor($session->getSessionStatus()),
                'borderColor' => $this->getStatusColor($session->getSessionStatus()),
                'textColor' => '#08131b',
                'editable' => $session->getSessionStatus() === 'Scheduled',
                'url' => $this->buildEditUrl($session, $scope),
                'extendedProps' => [
                    'status' => $session->getSessionStatus(),
                    'feedbackRating' => $latestFeedback?->getRating(),
                    'feedbackSentiment' => $latestFeedback?->getSentiment(),
                    'feedbackSignal' => $this->buildSignalLabel($latestFeedback),
                    'viewUrl' => $this->buildViewUrl($session, $scope),
                    'editUrl' => $this->buildEditUrl($session, $scope),
                    'personPrimary' => $session->getPatient()?->getName(),
                    'personSecondary' => $session->getPsychologist()?->getName(),
                ],
            ];
        }, array_values(array_filter($sessions, static fn (TherapySession $session): bool => $session->getSessionDate() !== null)));
    }

    /**
     * @return array<string, mixed>
     */
    public function normalizeSession(TherapySession $session, string $scope): array
    {
        $latestFeedback = $session->getLatestFeedback();
        $date = $this->dateInSessionTimezone($session->getSessionDate());

        return [
            'id' => $session->getId(),
            'status' => $session->getSessionStatus(),
            'title' => $this->buildResultTitle($session, $scope),
            'date' => $date?->format('D d M Y'),
            'time' => $date?->format('H:i'),
            'datetime' => $date?->format('Y-m-d\TH:i:s'),
            'duration' => $session->getDurationMinutes(),
            'patient' => $session->getPatient()?->getName(),
            'therapist' => $session->getPsychologist()?->getName(),
            'feedback_rating' => $latestFeedback?->getRating(),
            'feedback_sentiment' => $latestFeedback?->getSentiment(),
            'feedback_signal' => $this->buildSignalLabel($latestFeedback),
            'summary' => $this->buildSessionSummary($session, $latestFeedback),
            'view_url' => $this->buildViewUrl($session, $scope),
            'edit_url' => $this->buildEditUrl($session, $scope),
        ];
    }

    /**
     * @param TherapySession[] $sessions
     * @return array<int, array<string, string|int>>
     */
    private function buildSmartSuggestions(array $sessions, string $scope, string $query): array
    {
        $flagged = array_values(array_filter($sessions, function (TherapySession $session): bool {
            $feedback = $session->getLatestFeedback();

            return $feedback !== null
                && (
                    (($feedback->getRating() ?? 5) <= 2)
                    || $feedback->getSentiment() === 'Negative'
                );
        }));

        $upcoming = array_values(array_filter($sessions, function (TherapySession $session): bool {
            $date = $this->dateInSessionTimezone($session->getSessionDate());

            return $session->getSessionStatus() === 'Scheduled'
                && $date !== null
                && $date >= new \DateTimeImmutable('now', new \DateTimeZone(self::SESSION_TIMEZONE));
        }));

        $positive = array_values(array_filter($sessions, function (TherapySession $session): bool {
            $feedback = $session->getLatestFeedback();

            return $feedback !== null
                && (
                    (($feedback->getRating() ?? 0) >= 4)
                    || $feedback->getSentiment() === 'Positive'
                );
        }));

        $items = [];

        if ($flagged !== []) {
            $items[] = [
                'label' => 'Follow-up needed',
                'description' => sprintf('%d session(s) show low ratings or negative sentiment.', count($flagged)),
                'tone' => 'alert',
                'count' => count($flagged),
            ];
        }

        if ($upcoming !== []) {
            $items[] = [
                'label' => 'Upcoming queue',
                'description' => sprintf('%d scheduled session(s) are still ahead of you.', count($upcoming)),
                'tone' => 'info',
                'count' => count($upcoming),
            ];
        }

        if ($positive !== []) {
            $items[] = [
                'label' => 'Positive momentum',
                'description' => sprintf('%d reviewed session(s) are trending positive.', count($positive)),
                'tone' => 'success',
                'count' => count($positive),
            ];
        }

        if ($items === []) {
            $items[] = [
                'label' => 'Search is live',
                'description' => $query !== ''
                    ? sprintf('No standout signal for "%s" yet, but filters and sorting are active.', $query)
                    : sprintf('This %s workspace is ready for live filtering, sorting, and calendar moves.', $scope),
                'tone' => 'neutral',
                'count' => count($sessions),
            ];
        }

        return array_slice($items, 0, 3);
    }

    private function buildCalendarTitle(TherapySession $session, string $scope): string
    {
        return match ($scope) {
            'therapist' => $session->getPatient()?->getName() ?? 'Patient',
            'patient' => $session->getPsychologist()?->getName() ?? 'Therapist',
            default => sprintf(
                '%s / %s',
                $session->getPatient()?->getName() ?? 'Patient',
                $session->getPsychologist()?->getName() ?? 'Therapist'
            ),
        };
    }

    private function buildResultTitle(TherapySession $session, string $scope): string
    {
        return match ($scope) {
            'therapist' => sprintf(
                '%s with %s',
                $session->getSessionStatus(),
                $session->getPatient()?->getName() ?? 'your patient'
            ),
            'patient' => sprintf(
                '%s with %s',
                $session->getSessionStatus(),
                $session->getPsychologist()?->getName() ?? 'your therapist'
            ),
            default => sprintf(
                '%s: %s with %s',
                $session->getSessionStatus(),
                $session->getPatient()?->getName() ?? 'Patient',
                $session->getPsychologist()?->getName() ?? 'Therapist'
            ),
        };
    }

    private function buildSessionSummary(TherapySession $session, ?SessionFeedback $feedback): string
    {
        if ($feedback !== null) {
            $rating = $feedback->getRating();
            $sentiment = $feedback->getSentiment();

            if ($rating !== null && $sentiment !== null) {
                return sprintf('Latest feedback: %d/5 and %s sentiment.', $rating, strtolower($sentiment));
            }

            if ($rating !== null) {
                return sprintf('Latest feedback: %d/5 rating.', $rating);
            }
        }

        if ($session->getSessionStatus() === 'Scheduled') {
            return 'Scheduled session ready for calendar moves and quick editing.';
        }

        if ($session->getSessionStatus() === 'Cancelled' || $session->getSessionStatus() === 'Missed') {
            return 'Consider rescheduling with a suggested alternative slot.';
        }

        return 'No feedback signal recorded yet.';
    }

    private function buildSignalLabel(?SessionFeedback $feedback): ?string
    {
        if ($feedback === null) {
            return null;
        }

        if (($feedback->getRating() ?? 5) <= 2 || $feedback->getSentiment() === 'Negative') {
            return 'Needs follow-up';
        }

        if (($feedback->getRating() ?? 0) >= 4 || $feedback->getSentiment() === 'Positive') {
            return 'Strong outcome';
        }

        return 'Feedback logged';
    }

    private function buildViewUrl(TherapySession $session, string $scope): string
    {
        return match ($scope) {
            'therapist' => $this->urlGenerator->generate('front_therapist_session_show', ['id' => $session->getId()]),
            'patient' => $this->urlGenerator->generate('front_session_show', ['id' => $session->getId()]),
            default => $this->urlGenerator->generate('back_session_edit', ['id' => $session->getId()]),
        };
    }

    private function buildEditUrl(TherapySession $session, string $scope): string
    {
        return match ($scope) {
            'therapist' => $this->urlGenerator->generate('front_therapist_session_edit', ['id' => $session->getId()]),
            'patient' => $this->urlGenerator->generate('front_session_edit_patient', ['id' => $session->getId()]),
            default => $this->urlGenerator->generate('back_session_edit', ['id' => $session->getId()]),
        };
    }

    private function getStatusColor(string $status): string
    {
        return match ($status) {
            'Completed' => '#34d399',
            'Cancelled' => '#fb7185',
            'Missed' => '#f59e0b',
            default => '#38bdf8',
        };
    }

    private function dateInSessionTimezone(?\DateTimeInterface $date): ?\DateTimeImmutable
    {
        if ($date === null) {
            return null;
        }

        return \DateTimeImmutable::createFromFormat(
            'Y-m-d H:i:s',
            $date->format('Y-m-d H:i:s'),
            new \DateTimeZone(self::SESSION_TIMEZONE),
        ) ?: null;
    }
}
