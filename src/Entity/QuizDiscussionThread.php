<?php

namespace App\Entity;

use App\Repository\QuizDiscussionThreadRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: QuizDiscussionThreadRepository::class)]
#[ORM\Table(name: 'quiz_discussion_thread')]
class QuizDiscussionThread
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private int $id;

    #[ORM\ManyToOne(inversedBy: 'discussionThreads')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private QuizQuestion $question;

    #[ORM\Column(type: Types::TEXT)]
    #[Assert\NotBlank(message: 'Thread title is required.')]
    private string $title;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column]
    private int $replyCount = 0;

    /**
     * @var Collection<int, ThreadReply>
     */
    #[ORM\OneToMany(mappedBy: 'thread', targetEntity: ThreadReply::class, cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['createdAt' => 'DESC'])]
    private Collection $replies;

    public function __construct()
    {
        $this->replies = new ArrayCollection();
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getQuestion(): ?QuizQuestion
    {
        return isset($this->question) ? $this->question : null;
    }

    public function setQuestion(?QuizQuestion $question): static
    {
        if ($question === null) {
            unset($this->question);
            return $this;
        }

        $this->question = $question;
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

    public function getCreatedAt(): ?\DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function setCreatedAt(\DateTimeImmutable $createdAt): static
    {
        $this->createdAt = $createdAt;
        return $this;
    }

    public function getReplyCount(): int
    {
        return $this->replyCount;
    }

    public function setReplyCount(int $count): static
    {
        $this->replyCount = $count;
        return $this;
    }

    public function incrementReplyCount(): static
    {
        $this->replyCount++;
        return $this;
    }

    /**
     * @return Collection<int, ThreadReply>
     */
    public function getReplies(): Collection
    {
        return $this->replies;
    }

    public function addReply(ThreadReply $reply): static
    {
        if (!$this->replies->contains($reply)) {
            $this->replies->add($reply);
            $reply->setThread($this);
        }
        return $this;
    }

    public function removeReply(ThreadReply $reply): static
    {
        if ($this->replies->removeElement($reply)) {
            if ($reply->getThread() === $this) {
                $reply->setThread(null);
            }
        }
        return $this;
    }
}

