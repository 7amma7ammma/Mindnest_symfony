<?php

namespace App\Entity;

use App\Repository\UserStreakRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: UserStreakRepository::class)]
#[ORM\Table(name: 'user_streak')]
#[ORM\UniqueConstraint(name: 'unique_user_streak', columns: ['user_id', 'streak_type'])]
class UserStreak
{
    public const JOURNAL_STREAK = 'journal';
    public const QUIZ_STREAK = 'quiz';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private int $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'user_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\Column(length: 50)]
    private string $streakType;

    #[ORM\Column]
    private int $currentStreak = 0;

    #[ORM\Column]
    private int $bestStreak = 0;

    #[ORM\Column(type: 'date', nullable: true)]
    private ?\DateTimeInterface $lastActivityDate = null;

    #[ORM\Column(type: 'datetime')]
    private \DateTimeInterface $createdAt;

    #[ORM\Column(type: 'datetime')]
    private \DateTimeInterface $updatedAt;

    public function __construct()
    {
        $this->createdAt = new \DateTime();
        $this->updatedAt = new \DateTime();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUser(): ?User
    {
        return isset($this->user) ? $this->user : null;
    }

    public function setUser(?User $user): static
    {
        if ($user === null) {
            unset($this->user);
            return $this;
        }

        $this->user = $user;
        return $this;
    }

    public function getStreakType(): ?string
    {
        return isset($this->streakType) ? $this->streakType : null;
    }

    public function setStreakType(string $streakType): static
    {
        $this->streakType = $streakType;
        return $this;
    }

    public function getCurrentStreak(): int
    {
        return $this->currentStreak;
    }

    public function setCurrentStreak(int $currentStreak): static
    {
        $this->currentStreak = $currentStreak;
        return $this;
    }

    public function getBestStreak(): int
    {
        return $this->bestStreak;
    }

    public function setBestStreak(int $bestStreak): static
    {
        $this->bestStreak = $bestStreak;
        return $this;
    }

    public function getLastActivityDate(): ?\DateTimeInterface
    {
        return $this->lastActivityDate;
    }

    public function setLastActivityDate(?\DateTimeInterface $lastActivityDate): static
    {
        $this->lastActivityDate = $lastActivityDate;
        return $this;
    }

    public function getCreatedAt(): ?\DateTimeInterface
    {
        return $this->createdAt;
    }

    public function setCreatedAt(\DateTimeInterface $createdAt): static
    {
        $this->createdAt = $createdAt;
        return $this;
    }

    public function getUpdatedAt(): ?\DateTimeInterface
    {
        return $this->updatedAt;
    }

    public function setUpdatedAt(\DateTimeInterface $updatedAt): static
    {
        $this->updatedAt = $updatedAt;
        return $this;
    }

    public function isStreakActive(): bool
    {
        if (!$this->lastActivityDate) {
            return false;
        }

        $today = new \DateTimeImmutable();
        $lastDate = \DateTimeImmutable::createFromInterface($this->lastActivityDate);
        $daysDiff = $today->diff($lastDate)->days;

        return $daysDiff <= 1;
    }
}

