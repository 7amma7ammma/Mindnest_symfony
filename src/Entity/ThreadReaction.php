<?php

namespace App\Entity;

use App\Repository\ThreadReactionRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ThreadReactionRepository::class)]
#[ORM\Table(name: 'thread_reaction')]
#[ORM\UniqueConstraint(name: 'unique_reaction_per_user', columns: ['reply_id', 'user_id'])]
class ThreadReaction
{
    public const REACTIONS = [
        'relate' => '🤝 I relate',
        'support' => '💪 Stay strong',
        'encourage' => '✨ Keep going',
        'listen' => '👂 I hear you',
        'proud' => '🌟 I\'m proud',
    ];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private int $id;

    #[ORM\ManyToOne(inversedBy: 'reactions')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ThreadReply $reply;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\Column(length: 20)]
    private string $type = 'relate'; // relate, support, encourage, listen, proud

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getReply(): ?ThreadReply
    {
        return isset($this->reply) ? $this->reply : null;
    }

    public function setReply(?ThreadReply $reply): static
    {
        if ($reply === null) {
            unset($this->reply);
            return $this;
        }

        $this->reply = $reply;
        return $this;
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

    public function getType(): string
    {
        return $this->type;
    }

    public function setType(string $type): static
    {
        if (!array_key_exists($type, self::REACTIONS)) {
            throw new \InvalidArgumentException(sprintf('Invalid reaction type: %s', $type));
        }
        $this->type = $type;
        return $this;
    }

    public function getLabel(): string
    {
        return self::REACTIONS[$this->type] ?? $this->type;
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
}

