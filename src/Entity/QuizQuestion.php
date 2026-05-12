<?php

namespace App\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

#[ORM\Entity]
#[ORM\Table(name: 'quiz_question')]
#[ORM\Index(name: 'IDX_6033B00B853CD175', columns: ['quiz_id'])]
#[Assert\Callback('validateUniqueOptions')]
class QuizQuestion
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private int $id;

    #[ORM\ManyToOne(inversedBy: 'questions')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Quiz $quiz;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank(message: 'Question is required.')]
    #[Assert\Length(min: 5, minMessage: 'Question must be at least {{ limit }} characters long.')]
    private string $question;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank(message: 'Option A is required.')]
    private string $optionA;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank(message: 'Option B is required.')]
    private string $optionB;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank(message: 'Option C is required.')]
    private string $optionC;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank(message: 'Option D is required.')]
    private string $optionD;

    /**
     * @var Collection<int, QuizDiscussionThread>
     */
    #[ORM\OneToMany(mappedBy: 'question', targetEntity: QuizDiscussionThread::class, cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['createdAt' => 'DESC'])]
    private Collection $discussionThreads;

    public function __construct()
    {
        $this->discussionThreads = new ArrayCollection();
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

    public function getQuestion(): ?string
    {
        return isset($this->question) ? $this->question : null;
    }

    public function setQuestion(?string $question): static
    {
        if ($question === null) {
            unset($this->question);
            return $this;
        }

        $this->question = $question;

        return $this;
    }

    public function getOptionA(): ?string
    {
        return isset($this->optionA) ? $this->optionA : null;
    }

    public function setOptionA(?string $optionA): static
    {
        if ($optionA === null) {
            unset($this->optionA);
            return $this;
        }

        $this->optionA = $optionA;

        return $this;
    }

    public function getOptionB(): ?string
    {
        return isset($this->optionB) ? $this->optionB : null;
    }

    public function setOptionB(?string $optionB): static
    {
        if ($optionB === null) {
            unset($this->optionB);
            return $this;
        }

        $this->optionB = $optionB;

        return $this;
    }

    public function getOptionC(): ?string
    {
        return isset($this->optionC) ? $this->optionC : null;
    }

    public function setOptionC(?string $optionC): static
    {
        if ($optionC === null) {
            unset($this->optionC);
            return $this;
        }

        $this->optionC = $optionC;

        return $this;
    }

    public function getOptionD(): ?string
    {
        return isset($this->optionD) ? $this->optionD : null;
    }

    public function setOptionD(?string $optionD): static
    {
        if ($optionD === null) {
            unset($this->optionD);
            return $this;
        }

        $this->optionD = $optionD;

        return $this;
    }

    /**
     * @return Collection<int, QuizDiscussionThread>
     */
    public function getDiscussionThreads(): Collection
    {
        return $this->discussionThreads;
    }

    public function addDiscussionThread(QuizDiscussionThread $thread): static
    {
        if (!$this->discussionThreads->contains($thread)) {
            $this->discussionThreads->add($thread);
            $thread->setQuestion($this);
        }
        return $this;
    }

    public function removeDiscussionThread(QuizDiscussionThread $thread): static
    {
        if ($this->discussionThreads->removeElement($thread)) {
            if ($thread->getQuestion() === $this) {
                $thread->setQuestion(null);
            }
        }
        return $this;
    }

    public function validateUniqueOptions(ExecutionContextInterface $context): void
    {
        $options = [
            'A' => $this->optionA,
            'B' => $this->optionB,
            'C' => $this->optionC,
            'D' => $this->optionD,
        ];

        $normalizedToFields = [];

        foreach ($options as $label => $value) {
            $normalized = trim(mb_strtolower($value));
            if ($normalized === '') {
                continue;
            }

            $normalizedToFields[$normalized][] = $label;
        }

        foreach ($normalizedToFields as $labels) {
            if (count($labels) < 2) {
                continue;
            }

            foreach ($labels as $label) {
                $context->buildViolation('Each answer option must be different from the others.')
                    ->atPath('option' . $label)
                    ->addViolation();
            }
        }
    }
}

