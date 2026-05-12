<?php

namespace App\Entity;

use App\Repository\ExerciseProgressRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: ExerciseProgressRepository::class)]
#[ORM\Table(name: 'exercise_progress')]
#[ORM\UniqueConstraint(name: 'uq_ex_user', columns: ['exercise_id', 'user_id'])]
class ExerciseProgress
{
    public const STATUS_NOT_STARTED = 'Not Started';
    public const STATUS_IN_PROGRESS = 'In Progress';
    public const STATUS_COMPLETED = 'Completed';
    public const STATUS_SKIPPED = 'Skipped';

    public const STATUSES = [
        self::STATUS_NOT_STARTED,
        self::STATUS_IN_PROGRESS,
        self::STATUS_COMPLETED,
        self::STATUS_SKIPPED,
    ];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'progress_id', type: 'integer')]
    private int $progressId;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', referencedColumnName: 'id', nullable: false)]
    private User $user;

    #[ORM\ManyToOne(targetEntity: Exercise::class)]
    #[ORM\JoinColumn(name: 'exercise_id', referencedColumnName: 'exercise_id', nullable: false)]
    private Exercise $exercise;

    #[ORM\Column(type: 'string', length: 20)]
    #[Assert\Choice(choices: self::STATUSES, message: 'Please choose a valid progress status.')]
    private string $status = self::STATUS_NOT_STARTED;

    #[ORM\Column(name: 'updated_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $updatedAt;

    public function __construct()
    {
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getProgressId(): ?int
    {
        return $this->progressId;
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

    public function getExercise(): ?Exercise
    {
        return isset($this->exercise) ? $this->exercise : null;
    }

    public function setExercise(?Exercise $exercise): static
    {
        if ($exercise === null) {
            unset($this->exercise);
            return $this;
        }

        $this->exercise = $exercise;

        return $this;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function setStatus(string $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getUpdatedAt(): ?\DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function setUpdatedAt(?\DateTimeImmutable $updatedAt): static
    {
        $this->updatedAt = $updatedAt ?? new \DateTimeImmutable();

        return $this;
    }
}

