<?php

namespace App\Entity;

use App\Repository\ThreadReplyRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: ThreadReplyRepository::class)]
#[ORM\Table(name: 'thread_reply')]
class ThreadReply
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private int $id;

    #[ORM\ManyToOne(inversedBy: 'replies')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private QuizDiscussionThread $thread;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $author;

    #[ORM\Column(type: Types::TEXT)]
    #[Assert\NotBlank(message: 'Reply content is required.')]
    private string $content;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $updatedAt = null;

    #[ORM\Column]
    private int $reactionCount = 0;

    /**
     * @var Collection<int, ThreadReaction>
     */
    #[ORM\OneToMany(mappedBy: 'reply', targetEntity: ThreadReaction::class, cascade: ['persist', 'remove'], orphanRemoval: true)]
    private Collection $reactions;

    public function __construct()
    {
        $this->reactions = new ArrayCollection();
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getThread(): ?QuizDiscussionThread
    {
        return isset($this->thread) ? $this->thread : null;
    }

    public function setThread(?QuizDiscussionThread $thread): static
    {
        if ($thread === null) {
            unset($this->thread);
            return $this;
        }

        $this->thread = $thread;
        return $this;
    }

    public function getAuthor(): ?User
    {
        return isset($this->author) ? $this->author : null;
    }

    public function setAuthor(?User $author): static
    {
        if ($author === null) {
            unset($this->author);
            return $this;
        }

        $this->author = $author;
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

    public function getCreatedAt(): ?\DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function setCreatedAt(\DateTimeImmutable $createdAt): static
    {
        $this->createdAt = $createdAt;
        return $this;
    }

    public function getUpdatedAt(): ?\DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function setUpdatedAt(?\DateTimeImmutable $updatedAt): static
    {
        $this->updatedAt = $updatedAt;
        return $this;
    }

    public function getReactionCount(): int
    {
        return $this->reactionCount;
    }

    public function setReactionCount(int $count): static
    {
        $this->reactionCount = $count;
        return $this;
    }

    public function incrementReactionCount(): static
    {
        $this->reactionCount++;
        return $this;
    }

    /**
     * @return Collection<int, ThreadReaction>
     */
    public function getReactions(): Collection
    {
        return $this->reactions;
    }

    public function addReaction(ThreadReaction $reaction): static
    {
        if (!$this->reactions->contains($reaction)) {
            $this->reactions->add($reaction);
            $reaction->setReply($this);
        }
        return $this;
    }

    public function removeReaction(ThreadReaction $reaction): static
    {
        if ($this->reactions->removeElement($reaction)) {
            if ($reaction->getReply() === $this) {
                $reaction->setReply(null);
            }
        }
        return $this;
    }
}

