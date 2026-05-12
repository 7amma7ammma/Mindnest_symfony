<?php

namespace App\Service\Scheduling;

use App\Entity\TherapySession;
use App\Exception\SchedulingConflictException;
use App\Repository\TherapySessionRepository;

class SchedulingEngine
{
    private const SLOT_MINUTES = 30;
    private const MAX_SUGGESTION_ATTEMPTS = 336;
    private const SESSION_TIMEZONE = 'Africa/Tunis';

    public function __construct(
        private readonly TherapySessionRepository $sessionRepository,
    ) {}

    /**
     * @throws SchedulingConflictException
     */
    public function assertNoConflict(TherapySession $session): void
    {
        if ($session->getSessionStatus() === 'Cancelled') {
            return;
        }

        $start = $this->dateInSessionTimezone($session->getSessionDate());
        $duration = $session->getDurationMinutes();

        if ($start === null || $duration <= 0) {
            return;
        }

        $conflicts = $this->findConflicts(
            $session,
            $start,
            $this->buildEndTime($start, $duration),
            $session->getId(),
        );

        if ($conflicts === []) {
            return;
        }

        $suggestions = $this->suggestAlternativeSlots($session);

        $messages = array_map(function (TherapySession $conflict) use ($session): string {
            $conflictStart = $conflict->getSessionDate();
            if ($conflictStart === null) {
                return sprintf(
                    '%s already has a session with an unknown time window.',
                    $this->describeConflictParty($session, $conflict),
                );
            }

            $conflictEnd = $this->buildEndTime($conflictStart, $conflict->getDurationMinutes());

            return sprintf(
                '%s already has a session from %s to %s.',
                $this->describeConflictParty($session, $conflict),
                $conflictStart->format('D d M Y, H:i'),
                $conflictEnd->format('H:i'),
            );
        }, $conflicts);

        array_unshift($messages, 'This time slot overlaps an existing appointment.');

        throw new SchedulingConflictException(
            implode(' ', $messages),
            $conflicts,
            $suggestions,
        );
    }

    /**
     * @return \DateTimeInterface[]
     */
    public function suggestAlternativeSlots(
        TherapySession $session,
        int $count = 3,
        ?\DateTimeInterface $startingFrom = null,
    ): array {
        $duration = $session->getDurationMinutes();
        if ($duration <= 0) {
            return [];
        }

        $candidate = $this->dateInSessionTimezone($startingFrom ?? $session->getSessionDate());
        if ($candidate === null) {
            return [];
        }

        $candidate = $this->roundUpToNextSlot($candidate);

        $suggestions = [];
        for ($attempt = 0; $attempt < self::MAX_SUGGESTION_ATTEMPTS && count($suggestions) < $count; ++$attempt) {
            $end = $this->buildEndTime($candidate, $duration);

            if (
                $candidate > new \DateTimeImmutable('now', new \DateTimeZone(self::SESSION_TIMEZONE))
                && $this->findConflicts($session, $candidate, $end, $session->getId()) === []
            ) {
                $suggestions[] = clone $candidate;
            }

            $candidate = (clone $candidate)->modify('+' . self::SLOT_MINUTES . ' minutes');
        }

        return $suggestions;
    }

    /**
     * @return TherapySession[]
     */
    private function findConflicts(
        TherapySession $session,
        \DateTimeInterface $start,
        \DateTimeInterface $end,
        ?int $excludeSessionId = null,
    ): array {
        $conflicts = [];

        $therapist = $session->getPsychologist();
        if ($therapist?->getId() !== null) {
            foreach ($this->sessionRepository->findOverlappingForTherapist(
                $therapist->getId(),
                $start,
                $end,
                $excludeSessionId,
            ) as $overlap) {
                $conflicts[$overlap->getId() ?? spl_object_id($overlap)] = $overlap;
            }
        }

        $patient = $session->getPatient();
        if ($patient?->getId() !== null) {
            foreach ($this->sessionRepository->findOverlappingForPatient(
                $patient->getId(),
                $start,
                $end,
                $excludeSessionId,
            ) as $overlap) {
                $conflicts[$overlap->getId() ?? spl_object_id($overlap)] = $overlap;
            }
        }

        return array_values($conflicts);
    }

    private function buildEndTime(\DateTimeInterface $start, int $durationMinutes): \DateTimeImmutable
    {
        $convertedStart = $this->dateInSessionTimezone($start);

        return $convertedStart !== null
            ? $convertedStart->modify(sprintf('+%d minutes', $durationMinutes))
            : \DateTimeImmutable::createFromInterface($start)->modify(sprintf('+%d minutes', $durationMinutes));
    }

    private function roundUpToNextSlot(\DateTimeInterface $dateTime): \DateTimeImmutable
    {
        $rounded = \DateTimeImmutable::createFromInterface($dateTime);
        $minute = (int) $rounded->format('i');
        $second = (int) $rounded->format('s');

        if ($second > 0) {
            $rounded = $rounded->modify('+1 minute')->setTime(
                (int) $rounded->format('H'),
                (int) $rounded->format('i'),
                0,
            );
            $minute = (int) $rounded->format('i');
        }

        $remainder = $minute % self::SLOT_MINUTES;
        if ($remainder !== 0) {
            $rounded = $rounded->modify('+' . (self::SLOT_MINUTES - $remainder) . ' minutes');
        }

        return $rounded->setTime(
            (int) $rounded->format('H'),
            (int) $rounded->format('i'),
            0,
        );
    }

    private function describeConflictParty(TherapySession $proposed, TherapySession $existing): string
    {
        $therapistConflict = $proposed->getPsychologist()?->getId() === $existing->getPsychologist()?->getId();
        $patientConflict = $proposed->getPatient()?->getId() === $existing->getPatient()?->getId();

        if ($therapistConflict && $patientConflict) {
            return sprintf(
                'Therapist %s and patient %s',
                $existing->getPsychologist()?->getName() ?? 'Unknown therapist',
                $existing->getPatient()?->getName() ?? 'Unknown patient',
            );
        }

        if ($therapistConflict) {
            return sprintf('Therapist %s', $existing->getPsychologist()?->getName() ?? 'Unknown therapist');
        }

        return sprintf('Patient %s', $existing->getPatient()?->getName() ?? 'Unknown patient');
    }

    private function dateInSessionTimezone(?\DateTimeInterface $date): ?\DateTimeImmutable
    {
        if ($date === null) {
            return null;
        }

        $converted = \DateTimeImmutable::createFromFormat(
            'Y-m-d H:i:s',
            $date->format('Y-m-d H:i:s'),
            new \DateTimeZone(self::SESSION_TIMEZONE),
        );

        return $converted !== false
            ? $converted
            : \DateTimeImmutable::createFromInterface($date)->setTimezone(new \DateTimeZone(self::SESSION_TIMEZONE));
    }
}
