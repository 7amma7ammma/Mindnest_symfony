<?php

namespace App\Entity;

use App\Repository\CoachingRewardProgressRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: CoachingRewardProgressRepository::class)]
#[ORM\Table(name: 'coaching_reward_progress')]
#[ORM\UniqueConstraint(name: 'uq_coaching_reward_user', columns: ['user_id'])]
class CoachingRewardProgress
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private int $id;

    #[ORM\OneToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\Column(type: 'integer')]
    private int $xp = 0;

    /** @var string[] */
    #[ORM\Column(name: 'unlocked_badges', type: 'json')]
    private array $unlockedBadges = [];

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'updated_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $updatedAt;

    public function __construct()
    {
        $now = new \DateTimeImmutable();
        $this->createdAt = $now;
        $this->updatedAt = $now;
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

    public function getXp(): int
    {
        return $this->xp;
    }

    public function setXp(int $xp): static
    {
        $this->xp = max(0, $xp);

        return $this;
    }

    public function addXp(int $xp): static
    {
        $this->xp = max(0, $this->xp + $xp);

        return $this;
    }

    /**
     * @return string[]
     */
    public function getUnlockedBadges(): array
    {
        return $this->unlockedBadges;
    }

    /**
     * @param string[] $unlockedBadges
     */
    public function setUnlockedBadges(array $unlockedBadges): static
    {
        $this->unlockedBadges = array_values(array_unique(array_map('strval', $unlockedBadges)));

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


