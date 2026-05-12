<?php

namespace App\Entity;

use App\Repository\TherapySessionRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Ignore;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

#[ORM\Entity(repositoryClass: TherapySessionRepository::class)]
#[ORM\Table(name: 'therapysession')]
#[ORM\HasLifecycleCallbacks]
class TherapySession
{
    private const SESSION_TIMEZONE = 'Africa/Tunis';

    /**
     * All possible statuses:
     *   Scheduled → patient booked it
     *   Completed → system: both patient AND therapist joined the call
     *   Cancelled → patient cancelled manually
     *   Missed    → system: session time passed with no call
     *
     * Completed and Missed are SYSTEM-ONLY — patients cannot set these.
     */
    public const STATUSES = ['Scheduled', 'Completed', 'Cancelled', 'Missed'];

    /** Statuses the patient may set manually via a form */
    public const PATIENT_STATUSES = ['Scheduled', 'Cancelled'];

    public const CANCEL_REASONS = [
        'Schedule conflict'     => 'schedule_conflict',
        'Feeling better'        => 'feeling_better',
        'Financial reasons'     => 'financial_reasons',
        'Personal emergency'    => 'personal_emergency',
        'Therapist unavailable' => 'therapist_unavailable',
        'Other'                 => 'other',
    ];

    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[ORM\Column(name: 'session_id')]
    private int $id;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'psychologist_id', referencedColumnName: 'id', nullable: false)]
    #[Assert\NotNull(message: 'Please select a therapist.')]
    private User $psychologist;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', referencedColumnName: 'id', nullable: false)]
    #[Assert\NotNull(message: 'Patient is required.')]
    private User $patient;

    #[ORM\Column(name: 'session_date', type: Types::DATETIME_MUTABLE)]
    #[Assert\NotNull(message: 'Session date is required.')]
    private \DateTimeInterface $sessionDate;

    #[ORM\Column(name: 'duration_minutes')]
    #[Assert\NotNull(message: 'Duration is required.')]
    #[Assert\Choice(choices: [30, 45, 60, 90, 120], message: 'Invalid duration selected.')]
    private int $durationMinutes = 60;

    #[ORM\Column(name: 'session_status', length: 20)]
    #[Assert\Choice(choices: self::STATUSES, message: 'Invalid status.')]
    private string $sessionStatus = 'Scheduled';

    #[ORM\Column(name: 'session_notes', type: Types::TEXT, nullable: true)]
    #[Assert\Length(max: 1000, maxMessage: 'Notes cannot exceed 1000 characters.')]
    private ?string $sessionNotes = null;

    #[ORM\Column(name: 'created_at', type: Types::DATETIME_MUTABLE, nullable: true)]
    private ?\DateTimeInterface $createdAt = null;

    #[ORM\Column(name: 'rescheduled_from', type: Types::DATETIME_MUTABLE, nullable: true)]
    private ?\DateTimeInterface $rescheduledFrom = null;

    // ── Video call ───────────────────────────────────────────────────────────

    #[Ignore]
    #[ORM\Column(name: 'video_room_token', length: 120, nullable: true)]
    private ?string $videoRoomToken = null;

    #[ORM\Column(name: 'call_started_at', type: Types::DATETIME_MUTABLE, nullable: true)]
    private ?\DateTimeInterface $callStartedAt = null;

    #[ORM\Column(name: 'patient_joined_at', type: Types::DATETIME_MUTABLE, nullable: true)]
    private ?\DateTimeInterface $patientJoinedAt = null;

    #[ORM\Column(name: 'therapist_joined_at', type: Types::DATETIME_MUTABLE, nullable: true)]
    private ?\DateTimeInterface $therapistJoinedAt = null;

    // ── Cancellation ─────────────────────────────────────────────────────────

    #[ORM\Column(name: 'cancel_reason', length: 50, nullable: true)]
    private ?string $cancelReason = null;

    #[ORM\Column(name: 'cancel_reason_custom', length: 255, nullable: true)]
    private ?string $cancelReasonCustom = null;

    // ── Notifications ────────────────────────────────────────────────────────

    // options: ['default' => false] ensures MySQL always has a column default,
    // preventing NOT NULL constraint failures when the PHP default isn't sent.
    #[ORM\Column(name: 'reminder_sent', type: Types::BOOLEAN, options: ['default' => false])]
    private bool $reminderSent = false;

    // ── Feedbacks ────────────────────────────────────────────────────────────

    /** @var Collection<int, SessionFeedback> */
    #[ORM\OneToMany(mappedBy: 'session', targetEntity: SessionFeedback::class)]
    private Collection $feedbacks;

    public function __construct()
    {
        $this->feedbacks = new ArrayCollection();
    }

    #[ORM\PrePersist]
    public function onPrePersist(): void
    {
        $this->createdAt = new \DateTime();
    }

    // ── Status helpers ───────────────────────────────────────────────────────

    public function isScheduled(): bool { return $this->sessionStatus === 'Scheduled'; }
    public function isCompleted(): bool { return $this->sessionStatus === 'Completed'; }
    public function isCancelled(): bool { return $this->sessionStatus === 'Cancelled'; }
    public function isMissed(): bool    { return $this->sessionStatus === 'Missed'; }

    // ── Video call helpers ───────────────────────────────────────────────────

    public function hasCallBeenStarted(): bool  { return $this->callStartedAt !== null; }
    public function hasPatientJoined(): bool    { return $this->patientJoinedAt !== null; }
    public function hasTherapistJoined(): bool  { return $this->therapistJoinedAt !== null; }

    public function haveBothJoined(): bool
    {
        return $this->patientJoinedAt !== null && $this->therapistJoinedAt !== null;
    }

    public function isWindowExpired(): bool
    {
        if (!isset($this->sessionDate)) {
            return false;
        }

        $end = $this->getSessionDateInSessionTimezone()
            ?->modify(sprintf('+%d minutes', $this->durationMinutes));

        return $end !== null && $this->nowInSessionTimezone() > $end;
    }

    public function isCallWindowOpen(): bool
    {
        if (!isset($this->sessionDate)) {
            return false;
        }

        $start = $this->getSessionDateInSessionTimezone();
        if ($start === null) {
            return false;
        }

        $nowTs   = $this->nowInSessionTimezone()->getTimestamp();
        $startTs = $start->getTimestamp();
        $endTs   = $startTs + ($this->durationMinutes * 60);

        return $nowTs >= $startTs && $nowTs <= $endTs;
    }

    public function isWaitingRoomWindowOpen(int $openBeforeMinutes = 30): bool
    {
        $start = $this->getSessionDateInSessionTimezone();
        if ($start === null) {
            return false;
        }

        $nowTs = $this->nowInSessionTimezone()->getTimestamp();
        $openFromTs = $start->modify(sprintf('-%d minutes', $openBeforeMinutes))->getTimestamp();
        $endTs = $start->getTimestamp() + ($this->durationMinutes * 60);

        return $nowTs >= $openFromTs && $nowTs <= $endTs;
    }

    public function getMinutesUntilWaitingRoomOpens(int $openBeforeMinutes = 30): ?int
    {
        $start = $this->getSessionDateInSessionTimezone();
        if ($start === null) {
            return null;
        }

        $openFrom = $start->modify(sprintf('-%d minutes', $openBeforeMinutes));
        $seconds = $openFrom->getTimestamp() - $this->nowInSessionTimezone()->getTimestamp();

        if ($seconds <= 0) {
            return 0;
        }

        return (int) ceil($seconds / 60);
    }

    // ── Getters / setters ────────────────────────────────────────────────────

    public function getId(): ?int
    {
        return isset($this->id) ? $this->id : null;
    }

    public function getPsychologist(): ?User { return isset($this->psychologist) ? $this->psychologist : null; }
    public function setPsychologist(?User $v): static { if ($v === null) { unset($this->psychologist); return $this; } $this->psychologist = $v; return $this; }

    public function getPatient(): ?User { return isset($this->patient) ? $this->patient : null; }
    public function setPatient(?User $v): static { if ($v === null) { unset($this->patient); return $this; } $this->patient = $v; return $this; }

    public function getSessionDate(): ?\DateTimeInterface { return isset($this->sessionDate) ? $this->sessionDate : null; }
    public function setSessionDate(?\DateTimeInterface $v): static { if ($v === null) { unset($this->sessionDate); return $this; } $this->sessionDate = $v; return $this; }

    public function getDurationMinutes(): int { return $this->durationMinutes; }
    public function setDurationMinutes(int $v): static { $this->durationMinutes = $v; return $this; }

    public function getSessionStatus(): string { return $this->sessionStatus; }
    public function setSessionStatus(string $v): static { $this->sessionStatus = $v; return $this; }

    public function getSessionNotes(): ?string { return $this->sessionNotes; }
    public function setSessionNotes(?string $v): static { $this->sessionNotes = $v; return $this; }

    public function getCreatedAt(): ?\DateTimeInterface { return $this->createdAt; }

    public function getRescheduledFrom(): ?\DateTimeInterface { return $this->rescheduledFrom; }
    public function setRescheduledFrom(?\DateTimeInterface $v): static { $this->rescheduledFrom = $v; return $this; }

    public function getVideoRoomToken(): ?string { return $this->videoRoomToken; }
    public function setVideoRoomToken(?string $v): static { $this->videoRoomToken = $v; return $this; }

    public function getCallStartedAt(): ?\DateTimeInterface { return $this->callStartedAt; }
    public function setCallStartedAt(?\DateTimeInterface $v): static { $this->callStartedAt = $v; return $this; }

    public function getPatientJoinedAt(): ?\DateTimeInterface { return $this->patientJoinedAt; }
    public function setPatientJoinedAt(?\DateTimeInterface $v): static { $this->patientJoinedAt = $v; return $this; }

    public function getTherapistJoinedAt(): ?\DateTimeInterface { return $this->therapistJoinedAt; }
    public function setTherapistJoinedAt(?\DateTimeInterface $v): static { $this->therapistJoinedAt = $v; return $this; }

    public function isReminderSent(): bool { return $this->reminderSent; }
    public function setReminderSent(bool $v): static { $this->reminderSent = $v; return $this; }

    public function getCancelReason(): ?string { return $this->cancelReason; }
    public function setCancelReason(?string $v): static { $this->cancelReason = $v; return $this; }

    public function getCancelReasonCustom(): ?string { return $this->cancelReasonCustom; }
    public function setCancelReasonCustom(?string $v): static { $this->cancelReasonCustom = $v; return $this; }

    public function getDisplayCancelReason(): ?string
    {
        if ($this->cancelReason === 'no_show') {
            return 'Automatically missed - both participants did not join during the session window';
        }
        if ($this->cancelReason === 'other') {
            return $this->cancelReasonCustom ?: 'Other';
        }
        $flipped = array_flip(self::CANCEL_REASONS);
        return $flipped[$this->cancelReason] ?? $this->cancelReason;
    }

    // ── Feedbacks ────────────────────────────────────────────────────────────

    /** @return Collection<int, SessionFeedback> */
    public function getFeedbacks(): Collection { return $this->feedbacks; }

    public function getLatestFeedback(): ?SessionFeedback
    {
        $feedbacks = $this->feedbacks->toArray();
        usort($feedbacks, static fn (SessionFeedback $l, SessionFeedback $r): int =>
            ($r->getFeedbackDate()?->getTimestamp() ?? 0) <=> ($l->getFeedbackDate()?->getTimestamp() ?? 0)
        );
        return $feedbacks[0] ?? null;
    }

    public function addFeedback(SessionFeedback $feedback): static
    {
        if (!$this->feedbacks->contains($feedback)) {
            $this->feedbacks->add($feedback);
            $feedback->setSession($this);
        }
        return $this;
    }

    public function removeFeedback(SessionFeedback $feedback): static
    {
        if ($this->feedbacks->removeElement($feedback)) {
            if ($feedback->getSession() === $this) {
                $feedback->setSession(null);
            }
        }
        return $this;
    }

    // ── Validation ───────────────────────────────────────────────────────────

    #[Assert\Callback]
    public function validateScheduleRules(ExecutionContextInterface $context): void
    {
        if (!isset($this->sessionDate)) {
            return;
        }
        $sessionDate = $this->getSessionDateInSessionTimezone();
        if ($this->sessionStatus === 'Scheduled' && $sessionDate !== null && $sessionDate < $this->nowInSessionTimezone()) {
            $context->buildViolation('Scheduled sessions must be in the future.')
                ->atPath('sessionDate')
                ->addViolation();
        }
    }

    private function getSessionDateInSessionTimezone(): ?\DateTimeImmutable
    {
        if (!isset($this->sessionDate)) {
            return null;
        }

        return \DateTimeImmutable::createFromFormat(
            'Y-m-d H:i:s',
            $this->sessionDate->format('Y-m-d H:i:s'),
            new \DateTimeZone(self::SESSION_TIMEZONE),
        ) ?: null;
    }

    private function nowInSessionTimezone(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('now', new \DateTimeZone(self::SESSION_TIMEZONE));
    }
}

