<?php

namespace App\Entity;

use App\Repository\ReflectionLabelRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ReflectionLabelRepository::class)]
#[ORM\Table(name: 'reflection_label')]
class ReflectionLabel
{
    public const HIGH_STRESS = 'high_stress';
    public const BALANCED = 'balanced';
    public const SEEKING_SUPPORT = 'seeking_support';
    public const REFLECTIVE = 'reflective';

    public const LABELS = [
        self::HIGH_STRESS => '⚠️ High stress signal detected',
        self::BALANCED => '✅ Balanced emotional state',
        self::SEEKING_SUPPORT => '🤝 Seeking support pattern',
        self::REFLECTIVE => '💭 Reflective/insightful response',
    ];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private int $id;

    #[ORM\Column(length: 50)]
    private string $type = self::BALANCED;

    #[ORM\Column(length: 255)]
    private string $label = '';

    /**
     * @var Collection<int, QuizResult>
     */
    #[ORM\OneToMany(mappedBy: 'reflectionLabel', targetEntity: QuizResult::class)]
    private Collection $quizResults;

    public function __construct(string $type = self::BALANCED)
    {
        $this->type = $type;
        $this->label = self::LABELS[$type] ?? $type;
        $this->quizResults = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function setType(string $type): static
    {
        if (!array_key_exists($type, self::LABELS)) {
            throw new \InvalidArgumentException(sprintf('Invalid reflection label type: %s', $type));
        }
        $this->type = $type;
        $this->label = self::LABELS[$type];
        return $this;
    }

    public function getLabel(): string
    {
        return $this->label;
    }

    public function setLabel(string $label): static
    {
        $this->label = $label;
        return $this;
    }

    /**
     * @return Collection<int, QuizResult>
     */
    public function getQuizResults(): Collection
    {
        return $this->quizResults;
    }

    public function addQuizResult(QuizResult $quizResult): static
    {
        if (!$this->quizResults->contains($quizResult)) {
            $this->quizResults->add($quizResult);
            $quizResult->setReflectionLabel($this);
        }
        return $this;
    }

    public function removeQuizResult(QuizResult $quizResult): static
    {
        if ($this->quizResults->removeElement($quizResult)) {
            if ($quizResult->getReflectionLabel() === $this) {
                $quizResult->setReflectionLabel(null);
            }
        }
        return $this;
    }
}

