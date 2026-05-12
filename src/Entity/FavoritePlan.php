<?php

namespace App\Entity;

use App\Repository\FavoritePlanRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: FavoritePlanRepository::class)]
#[ORM\Table(name: 'favorite_plans')]
class FavoritePlan
{
    #[ORM\Id]
    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    private User $user;

    #[ORM\Id]
    #[ORM\ManyToOne(targetEntity: CoachingPlan::class)]
    #[ORM\JoinColumn(name: 'plan_id', referencedColumnName: 'plan_id', onDelete: 'CASCADE')]
    private CoachingPlan $plan;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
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

    public function getPlan(): ?CoachingPlan
    {
        return isset($this->plan) ? $this->plan : null;
    }

    public function setPlan(?CoachingPlan $plan): static
    {
        if ($plan === null) {
            unset($this->plan);
            return $this;
        }

        $this->plan = $plan;

        return $this;
    }

    public function getCreatedAt(): ?\DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function setCreatedAt(?\DateTimeImmutable $createdAt): static
    {
        $this->createdAt = $createdAt ?? new \DateTimeImmutable();

        return $this;
    }
}
