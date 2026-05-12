<?php

namespace App\Entity;

use App\Repository\SessionFeedbackRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: SessionFeedbackRepository::class)]
#[ORM\Table(name: 'sessionfeedback')]
#[ORM\HasLifecycleCallbacks]
class SessionFeedback
{
    /** Possible values returned by APILayer sentiment analysis */
    public const SENTIMENTS = ['Positive', 'Negative', 'Neutral', 'Mixed'];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'feedback_id')]
    private int $id;

    #[ORM\ManyToOne(targetEntity: TherapySession::class, inversedBy: 'feedbacks')]
    #[ORM\JoinColumn(name: 'session_id', referencedColumnName: 'session_id', nullable: false, onDelete: 'CASCADE')]
    #[Assert\NotNull(message: 'Please choose a session.')]
    private TherapySession $session;

    #[ORM\Column(name: 'patient_id')]
    private int $patientId = 1;

    #[ORM\Column(type: 'smallint', nullable: true)]
    #[Assert\Range(min: 1, max: 5, notInRangeMessage: 'Rating must be between 1 and 5.')]
    private ?int $rating = null;

    #[ORM\Column(name: 'feedback_comment', type: Types::TEXT, nullable: true)]
    #[Assert\NotBlank(message: 'Please share your feedback.')]
    private ?string $comment = null;

    #[ORM\Column(name: 'feedback_date', type: Types::DATETIME_MUTABLE, nullable: true)]
    private ?\DateTimeInterface $feedbackDate = null;

    // ── Sentiment analysis (APILayer) ────────────────────────────────────────

    /**
     * Sentiment label returned by APILayer: Positive | Negative | Neutral | Mixed.
     * Populated asynchronously after feedback is saved.
     */
    #[ORM\Column(name: 'sentiment', length: 30, nullable: true)]
    private ?string $sentiment = null;

    /**
     * Confidence score returned by APILayer (0.0 – 1.0).
     */
    #[ORM\Column(name: 'sentiment_score', type: Types::FLOAT, nullable: true)]
    private ?float $sentimentScore = null;

    // ── Lifecycle ────────────────────────────────────────────────────────────

    #[ORM\PrePersist]
    public function onPrePersist(): void
    {
        $this->feedbackDate = new \DateTime();
    }

    // ── Getters / setters ────────────────────────────────────────────────────

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getSession(): ?TherapySession
    {
        return isset($this->session) ? $this->session : null;
    }

    public function setSession(?TherapySession $session): static
    {
        if ($session === null) {
            unset($this->session);
            return $this;
        }

        $this->session = $session;
        return $this;
    }

    public function getPatientId(): int
    {
        return $this->patientId;
    }

    public function setPatientId(int $patientId): static
    {
        $this->patientId = $patientId;
        return $this;
    }

    public function getRating(): ?int
    {
        return $this->rating;
    }

    public function setRating(?int $rating): static
    {
        $this->rating = $rating;
        return $this;
    }

    public function getComment(): ?string
    {
        return $this->comment;
    }

    public function setComment(?string $comment): static
    {
        $this->comment = $comment;
        return $this;
    }

    public function getFeedbackDate(): ?\DateTimeInterface
    {
        return $this->feedbackDate;
    }

    // ── Sentiment ────────────────────────────────────────────────────────────

    public function getSentiment(): ?string
    {
        return $this->sentiment;
    }

    public function setSentiment(?string $sentiment): static
    {
        $this->sentiment = $sentiment;
        return $this;
    }

    public function getSentimentScore(): ?float
    {
        return $this->sentimentScore;
    }

    public function setSentimentScore(?float $sentimentScore): static
    {
        $this->sentimentScore = $sentimentScore;
        return $this;
    }

    /** Returns a CSS-friendly class for the sentiment badge. */
    public function getSentimentCssClass(): string
    {
        return match ($this->sentiment) {
            'Positive' => 'sentiment-positive',
            'Negative' => 'sentiment-negative',
            'Neutral'  => 'sentiment-neutral',
            default    => 'sentiment-unknown',
        };
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    public function getStars(): string
    {
        return str_repeat('★', $this->rating ?? 0) . str_repeat('☆', 5 - ($this->rating ?? 0));
    }
}
