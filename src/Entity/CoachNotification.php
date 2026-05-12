<?php

namespace App\Entity;

use App\Repository\CoachNotificationRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: CoachNotificationRepository::class)]
#[ORM\Table(name: 'coach_notifications')]
class CoachNotification
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private int $id;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'coach_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private User $coach;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'patient_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?User $patient = null;

    #[ORM\ManyToOne(targetEntity: CoachingPlan::class)]
    #[ORM\JoinColumn(name: 'plan_id', referencedColumnName: 'plan_id', nullable: true, onDelete: 'SET NULL')]
    private ?CoachingPlan $plan = null;

    #[ORM\Column(length: 255)]
    private string $message = '';

    #[ORM\Column(name: 'is_read', type: 'boolean')]
    private bool $isRead = false;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCoach(): ?User
    {
        return isset($this->coach) ? $this->coach : null;
    }

    public function setCoach(?User $coach): static
    {
        if ($coach === null) {
            unset($this->coach);
            return $this;
        }

        $this->coach = $coach;

        return $this;
    }

    public function getPatient(): ?User
    {
        return $this->patient;
    }

    public function setPatient(?User $patient): static
    {
        $this->patient = $patient;

        return $this;
    }

    public function getPlan(): ?CoachingPlan
    {
        return $this->plan;
    }

    public function setPlan(?CoachingPlan $plan): static
    {
        $this->plan = $plan;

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

    public function isRead(): bool
    {
        return $this->isRead;
    }

    public function setIsRead(bool $isRead): static
    {
        $this->isRead = $isRead;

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


