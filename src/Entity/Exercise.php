<?php

namespace App\Entity;

use App\Repository\ExerciseRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: ExerciseRepository::class)]
#[ORM\Table(name: 'exercise')]
class Exercise
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'exercise_id', type: 'integer')]
    private int $exerciseId;

    #[ORM\Column(type: 'text')]
    #[Assert\NotBlank(
        message: 'Description is required',
        normalizer: 'trim'
    )]
    private string $description;

    #[ORM\Column(type: 'integer')]
    #[Assert\NotBlank(message: 'Duration is required')]
    #[Assert\GreaterThan(value: 1, message: 'Duration must be more than 1 minute')]
    private int $duration;

    #[ORM\Column(name: 'difficulty_level', type: 'string', length: 50)]
    #[Assert\NotBlank(
        message: 'Difficulty level is required',
        normalizer: 'trim'
    )]
    private string $difficultyLevel;

    #[ORM\Column(type: 'string', length: 100)]
    #[Assert\NotBlank(
        message: 'Title is required',
        normalizer: 'trim'
    )]
    #[Assert\Length(
        max: 100,
        maxMessage: 'Title cannot exceed 100 characters'
    )]
    private string $title;

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private ?string $image = null;

    #[ORM\ManyToOne(inversedBy: 'exercises')]
    #[ORM\JoinColumn(name: 'plan_id', referencedColumnName: 'plan_id', nullable: false)]
    #[Assert\NotBlank(message: 'Coaching plan is required')]
    private CoachingPlan $coachingPlan;

    public function getExerciseId(): ?int
    {
        return $this->exerciseId;
    }

    public function getDescription(): ?string
    {
        return isset($this->description) ? $this->description : null;
    }

    public function setDescription(?string $description): static
    {
        if ($description === null) {
            unset($this->description);
            return $this;
        }

        $this->description = $description;
        return $this;
    }

    public function getDuration(): ?int
    {
        return isset($this->duration) ? $this->duration : null;
    }

    public function setDuration(?int $duration): static
    {
        if ($duration === null) {
            unset($this->duration);
            return $this;
        }

        $this->duration = $duration;
        return $this;
    }

    public function getDifficultyLevel(): ?string
    {
        return isset($this->difficultyLevel) ? $this->difficultyLevel : null;
    }

    public function setDifficultyLevel(?string $difficultyLevel): static
    {
        if ($difficultyLevel === null) {
            unset($this->difficultyLevel);
            return $this;
        }

        $this->difficultyLevel = $difficultyLevel;
        return $this;
    }

    public function getTitle(): ?string
    {
        return isset($this->title) ? $this->title : null;
    }

    public function setTitle(?string $title): static
    {
        if ($title === null) {
            unset($this->title);
            return $this;
        }

        $this->title = $title;
        return $this;
    }

    public function getImage(): ?string
    {
        return $this->image;
    }

    public function getImageFilename(): ?string
    {
        $path = trim((string) $this->image);
        if ($path === '') {
            return null;
        }

        $filename = basename(str_replace('\\', '/', $path));

        return $filename !== '' ? $filename : null;
    }

    public function setImage(?string $image): static
    {
        $this->image = $image;
        return $this;
    }

    public function getCoachingPlan(): ?CoachingPlan
    {
        return isset($this->coachingPlan) ? $this->coachingPlan : null;
    }

    public function setCoachingPlan(?CoachingPlan $coachingPlan): static
    {
        if ($coachingPlan === null) {
            unset($this->coachingPlan);
            return $this;
        }

        $this->coachingPlan = $coachingPlan;
        return $this;
    }
}

