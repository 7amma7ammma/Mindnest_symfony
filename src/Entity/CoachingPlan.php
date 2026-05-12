<?php

namespace App\Entity;

use App\Repository\CoachingPlanRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: CoachingPlanRepository::class)]
#[ORM\Table(name: 'coaching_plan')]
class CoachingPlan
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'plan_id', type: 'integer')]
    private int $planId;

    #[ORM\Column(name: 'user_id', type: 'integer')]
    #[Assert\NotBlank(message: 'User ID is required')]
    #[Assert\Positive(message: 'User ID must be a positive number')]
    private int $userId;

    #[ORM\Column(type: 'string', length: 50)]
    #[Assert\NotBlank(
        message: 'Title is required',
        normalizer: 'trim'
    )]
    #[Assert\Length(
        max: 50,
        maxMessage: 'Title cannot exceed 50 characters'
    )]
    private string $title;

    #[ORM\Column(type: 'text', nullable: true)]
    #[Assert\NotBlank(
        message: 'Description is required',
        normalizer: 'trim'
    )]
    private ?string $description = null;

    #[ORM\Column(type: 'text')]
    #[Assert\NotBlank(
        message: 'Goals are required',
        normalizer: 'trim'
    )]
    private string $goals;

    #[ORM\Column(name: 'image_path', type: 'string', length: 255, nullable: true)]
    private ?string $imagePath = null;

    /**
     * @var Collection<int, Exercise>
     */
    #[ORM\OneToMany(mappedBy: 'coachingPlan', targetEntity: Exercise::class)]
    private Collection $exercises;

    public function __construct()
    {
        $this->exercises = new ArrayCollection();
    }

    public function getPlanId(): ?int
    {
        return isset($this->planId) ? $this->planId : null;
    }

    public function getUserId(): ?int
    {
        return isset($this->userId) ? $this->userId : null;
    }

    public function setUserId(?int $userId): static
    {
        if ($userId === null) {
            unset($this->userId);
            return $this;
        }

        $this->userId = $userId;
        return $this;
    }

    public function getTitle(): ?string
    {
        return isset($this->title) ? $this->title : null;
    }

    public function setTitle(string $title): static
    {
        $this->title = $title;
        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = $description;
        return $this;
    }

    public function getGoals(): ?string
    {
        return isset($this->goals) ? $this->goals : null;
    }

    public function setGoals(string $goals): static
    {
        $this->goals = $goals;
        return $this;
    }

    public function getImagePath(): ?string
    {
        return $this->imagePath;
    }

    public function getImageFilename(): ?string
    {
        $path = trim((string) $this->imagePath);
        if ($path === '') {
            return null;
        }

        $filename = basename(str_replace('\\', '/', $path));

        return $filename !== '' ? $filename : null;
    }

    public function setImagePath(?string $imagePath): static
    {
        $this->imagePath = $imagePath;
        return $this;
    }

    /**
     * @return Collection<int, Exercise>
     */
    public function getExercises(): Collection
    {
        return $this->exercises;
    }

    public function addExercise(Exercise $exercise): static
    {
        if (!$this->exercises->contains($exercise)) {
            $this->exercises->add($exercise);
            $exercise->setCoachingPlan($this);
        }

        return $this;
    }

    public function removeExercise(Exercise $exercise): static
    {
        if ($this->exercises->removeElement($exercise)) {
            if ($exercise->getCoachingPlan() === $this) {
                $exercise->setCoachingPlan(null);
            }
        }

        return $this;
    }

    public function __toString(): string
    {
        return $this->title ?? '';
    }
}
