<?php

namespace App\Entity;

use App\Repository\QuizDirectMessageRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: QuizDirectMessageRepository::class)]
#[ORM\Table(name: 'quiz_direct_message')]
class QuizDirectMessage
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private int $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Quiz $quiz;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $participantOne;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $participantTwo;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $sender;

    #[ORM\Column(type: Types::TEXT)]
    #[Assert\NotBlank(message: 'Message cannot be empty.')]
    #[Assert\Length(max: 2000, maxMessage: 'Message cannot exceed {{ limit }} characters.')]
    private string $message = '';

    #[ORM\Column(length: 2048, nullable: true)]
    private ?string $gifUrl = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getQuiz(): ?Quiz
    {
        return isset($this->quiz) ? $this->quiz : null;
    }

    public function setQuiz(?Quiz $quiz): static
    {
        if ($quiz === null) {
            unset($this->quiz);
            return $this;
        }

        $this->quiz = $quiz;

        return $this;
    }

    public function getParticipantOne(): ?User
    {
        return isset($this->participantOne) ? $this->participantOne : null;
    }

    public function setParticipantOne(?User $participantOne): static
    {
        if ($participantOne === null) {
            unset($this->participantOne);
            return $this;
        }

        $this->participantOne = $participantOne;

        return $this;
    }

    public function getParticipantTwo(): ?User
    {
        return isset($this->participantTwo) ? $this->participantTwo : null;
    }

    public function setParticipantTwo(?User $participantTwo): static
    {
        if ($participantTwo === null) {
            unset($this->participantTwo);
            return $this;
        }

        $this->participantTwo = $participantTwo;

        return $this;
    }

    public function getSender(): ?User
    {
        return isset($this->sender) ? $this->sender : null;
    }

    public function setSender(?User $sender): static
    {
        if ($sender === null) {
            unset($this->sender);
            return $this;
        }

        $this->sender = $sender;

        return $this;
    }

    public function getMessage(): string
    {
        return $this->message;
    }

    public function setMessage(string $message): static
    {
        $this->message = $message;

        return $this;
    }

    public function getGifUrl(): ?string
    {
        return $this->gifUrl;
    }

    public function setGifUrl(?string $gifUrl): static
    {
        $this->gifUrl = $gifUrl;

        return $this;
    }

    public function getCreatedAt(): ?\DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function setCreatedAt(\DateTimeImmutable $createdAt): static
    {
        $this->createdAt = $createdAt;

        return $this;
    }
}

