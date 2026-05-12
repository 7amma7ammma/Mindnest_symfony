<?php

namespace App\Entity;

use App\Repository\QuizRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: QuizRepository::class)]
#[ORM\Table(name: 'quiz')]
class Quiz
{
    

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private int $id;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank(message: 'Quiz title is required.')]
    #[Assert\Length(min: 3, minMessage: 'Quiz title must be at least {{ limit }} characters long.')]
    private string $title;

    #[ORM\Column(length: 120, nullable: true)]
    #[Assert\NotBlank(message: 'Category is required.')]
    #[Assert\Length(max: 120, maxMessage: 'Category cannot be longer than {{ limit }} characters.')]
    private ?string $category = null;

    

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => false])]
    private bool $pinned = false;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $pinnedAt = null;

    /**
     * @var Collection<int, QuizQuestion>
     */
    #[ORM\OneToMany(mappedBy: 'quiz', targetEntity: QuizQuestion::class, cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['id' => 'ASC'])]
    #[Assert\Count(min: 1, minMessage: 'Add at least one question to the quiz.')]
    #[Assert\Valid]
    private Collection $questions;

    /**
     * @var Collection<int, QuizResult>
     */
    #[ORM\OneToMany(mappedBy: 'quiz', targetEntity: QuizResult::class, cascade: ['remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['completedAt' => 'DESC'])]
    private Collection $results;

    /**
     * @var Collection<int, QuizBook>
     */
    #[ORM\OneToMany(mappedBy: 'quiz', targetEntity: QuizBook::class, cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['recommendedAt' => 'DESC'])]
    private Collection $books;

    public function __construct()
    {
        $this->questions = new ArrayCollection();
        $this->results = new ArrayCollection();
        $this->books = new ArrayCollection();
        $this->createdAt = new \DateTimeImmutable();
    }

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

    public function getCategory(): ?string
    {
        return $this->category;
    }

    public function setCategory(?string $category): static
    {
        $this->category = $category ? trim($category) : null;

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

    /**
     * @return Collection<int, QuizQuestion>
     */
    public function getQuestions(): Collection
    {
        return $this->questions;
    }

    public function addQuestion(QuizQuestion $question): static
    {
        if (!$this->questions->contains($question)) {
            $this->questions->add($question);
            $question->setQuiz($this);
        }

        return $this;
    }

    public function removeQuestion(QuizQuestion $question): static
    {
        if ($this->questions->removeElement($question) && $question->getQuiz() === $this) {
            $question->setQuiz(null);
        }

        return $this;
    }

    /**
     * @return Collection<int, QuizResult>
     */
    public function getResults(): Collection
    {
        return $this->results;
    }

    public function getQuestionCount(): int
    {
        return $this->questions->count();
    }

    public function getPlayCount(): int
    {
        return $this->results->count();
    }

    public function getBestScore(): ?int
    {
        $bestScore = null;

        foreach ($this->results as $result) {
            $score = $result->getScore();
            if (null === $bestScore || $score > $bestScore) {
                $bestScore = $score;
            }
        }

        return $bestScore;
    }

    public function isPinned(): bool
    {
        return $this->pinned;
    }

    public function setPinned(bool $pinned): static
    {
        $this->pinned = $pinned;

        return $this;
    }

    public function getPinnedAt(): ?\DateTimeImmutable
    {
        return $this->pinnedAt;
    }

    public function setPinnedAt(?\DateTimeImmutable $pinnedAt): static
    {
        $this->pinnedAt = $pinnedAt;

        return $this;
    }

    /**
     * @return Collection<int, QuizBook>
     */
    public function getBooks(): Collection
    {
        return $this->books;
    }

    public function addBook(QuizBook $quizBook): static
    {
        if (!$this->books->contains($quizBook)) {
            $this->books->add($quizBook);
            $quizBook->setQuiz($this);
        }
        return $this;
    }

    public function removeBook(QuizBook $quizBook): static
    {
        if ($this->books->removeElement($quizBook)) {
            if ($quizBook->getQuiz() === $this) {
                $quizBook->setQuiz(null);
            }
        }
        return $this;
    }
}

