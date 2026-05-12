<?php

namespace App\Entity;

use App\Repository\QuizBookRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: QuizBookRepository::class)]
#[ORM\Table(name: 'quiz_book')]
class QuizBook
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private int $id;

    #[ORM\ManyToOne(inversedBy: 'books')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Quiz $quiz;

    #[ORM\ManyToOne(inversedBy: 'quizzes')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Book $book;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $recommendationNotes = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $recommendedAt;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true)]
    private ?User $recommendedBy = null;

    public function __construct()
    {
        $this->recommendedAt = new \DateTimeImmutable();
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

    public function getBook(): ?Book
    {
        return isset($this->book) ? $this->book : null;
    }

    public function setBook(?Book $book): static
    {
        if ($book === null) {
            unset($this->book);
            return $this;
        }

        $this->book = $book;
        return $this;
    }

    public function getRecommendationNotes(): ?string
    {
        return $this->recommendationNotes;
    }

    public function setRecommendationNotes(?string $notes): static
    {
        $this->recommendationNotes = $notes;
        return $this;
    }

    public function getRecommendedAt(): ?\DateTimeImmutable
    {
        return $this->recommendedAt;
    }

    public function setRecommendedAt(\DateTimeImmutable $recommendedAt): static
    {
        $this->recommendedAt = $recommendedAt;
        return $this;
    }

    public function getRecommendedBy(): ?User
    {
        return $this->recommendedBy;
    }

    public function setRecommendedBy(?User $user): static
    {
        $this->recommendedBy = $user;
        return $this;
    }
}

