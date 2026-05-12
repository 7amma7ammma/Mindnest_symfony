<?php

namespace App\Entity;

use App\Repository\JournalRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: JournalRepository::class)]
#[ORM\Table(name: 'journal')]
class Journal
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private int $id;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank(message: 'Title is required.')]
    #[Assert\Length(min: 3, minMessage: 'Title must be at least {{ limit }} characters long.')]
    private string $title;

    #[ORM\Column(type: Types::TEXT)]
    #[Assert\NotBlank(message: 'Content is required.')]
    #[Assert\Length(min: 5, minMessage: 'Content must be at least {{ limit }} characters long.')]
    private string $content;

    #[ORM\Column(length: 50, nullable: false)]
    #[Assert\NotBlank(message: 'Mood is required.')]
    #[Assert\Length(max: 50, maxMessage: 'Mood cannot be longer than {{ limit }} characters.')]
    private string $mood;

    #[ORM\Column(type: Types::DATETIME_MUTABLE)]
    #[Assert\NotNull(message: 'Date is required.')]
    #[Assert\Type(type: \DateTimeInterface::class, message: 'Please enter a valid date and time.')]
    private \DateTimeInterface $date;

    public function __construct()
    {
        $this->date = new \DateTimeImmutable();
    }

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', referencedColumnName: 'id', nullable: true)]
    private ?User $user = null;

    public function getId(): ?int
    {
        return $this->id;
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

    public function getContent(): ?string
    {
        return isset($this->content) ? $this->content : null;
    }

    public function setContent(string $content): static
    {
        $this->content = $content;

        return $this;
    }

    public function getMood(): ?string
    {
        return isset($this->mood) ? $this->mood : null;
    }

    public function setMood(?string $mood): static
    {
        if ($mood === null) {
            unset($this->mood);
            return $this;
        }

        $this->mood = $mood;

        return $this;
    }

    public function getDate(): ?\DateTimeInterface
    {
        return $this->date;
    }

    public function setDate(\DateTimeInterface $date): static
    {
        $this->date = $date;

        return $this;
    }

    public function getUser(): ?User
    {
        return $this->user;
    }

    public function setUser(?User $user): static
    {
        $this->user = $user;

        return $this;
    }
}

