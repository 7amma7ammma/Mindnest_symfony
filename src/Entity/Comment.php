<?php

namespace App\Entity;

use App\Repository\CommentRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: CommentRepository::class)]
#[ORM\Table(name: 'comments')]
class Comment
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private int $id;

    #[ORM\ManyToOne(inversedBy: 'comments')]
    #[ORM\JoinColumn(name: 'content_id', referencedColumnName: 'id', nullable: false)]
    private Content $content;

    #[ORM\Column(name: 'user_id')]
    private int $userId;

    #[ORM\Column(length: 1000)]
    #[Assert\NotBlank(message: 'Please enter a comment before submitting.')]
    #[Assert\Length(min: 2, max: 1000, minMessage: 'The comment must be at least {{ limit }} characters long.', maxMessage: 'The comment cannot be longer than {{ limit }} characters.')]
    private string $text;

    #[ORM\Column(name: 'created_at')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column]
    private int $upvotes = 0;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
    }

    #[ORM\Column(name: 'upvoters_json', type: Types::TEXT, nullable: true)]
    private ?string $upvotersJson = null;

    #[ORM\Column(name: 'downvoters_json', type: Types::TEXT, nullable: true)]
    private ?string $downvotersJson = null;

    #[ORM\Column(name: 'sentiment_label', length: 24, nullable: true)]
    private ?string $sentimentLabel = null;

    #[ORM\Column(name: 'sentiment_score', type: Types::FLOAT, nullable: true)]
    private ?float $sentimentScore = null;

    #[ORM\Column(name: 'moderation_status', length: 24, options: ['default' => 'approved'])]
    private string $moderationStatus = 'approved';

    #[ORM\Column(name: 'moderation_reason', length: 255, nullable: true)]
    private ?string $moderationReason = null;

    #[ORM\Column(name: 'moderated_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $moderatedAt = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getContent(): ?Content
    {
        return isset($this->content) ? $this->content : null;
    }

    public function setContent(?Content $content): static
    {
        if ($content === null) {
            unset($this->content);
            return $this;
        }

        $this->content = $content;

        return $this;
    }

    public function getUserId(): ?int
    {
        return isset($this->userId) ? $this->userId : null;
    }

    public function setUserId(int $userId): static
    {
        $this->userId = $userId;

        return $this;
    }

    public function getText(): ?string
    {
        return isset($this->text) ? $this->text : null;
    }

    public function setText(string $text): static
    {
        $this->text = $text;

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

    public function getUpvotes(): ?int
    {
        return $this->upvotes;
    }

    public function setUpvotes(int $upvotes): static
    {
        $this->upvotes = $upvotes;

        return $this;
    }

    public function getUpvotersJson(): ?string
    {
        return $this->upvotersJson;
    }

    public function setUpvotersJson(?string $upvotersJson): static
    {
        $this->upvotersJson = $upvotersJson;

        return $this;
    }

    public function getDownvotersJson(): ?string
    {
        return $this->downvotersJson;
    }

    public function setDownvotersJson(?string $downvotersJson): static
    {
        $this->downvotersJson = $downvotersJson;

        return $this;
    }

    public function getDownvotes(): int
    {
        return count($this->decodeVoteJson($this->downvotersJson));
    }

    public function getScore(): int
    {
        return $this->upvotes - $this->getDownvotes();
    }

    public function getSentimentLabel(): ?string
    {
        return $this->sentimentLabel;
    }

    public function setSentimentLabel(?string $sentimentLabel): static
    {
        $this->sentimentLabel = $sentimentLabel;

        return $this;
    }

    public function getSentimentScore(): ?float
    {
        return $this->sentimentScore;
    }

    public function setSentimentScore(?float $sentimentScore): static
    {
        $this->sentimentScore = $sentimentScore;

        return $this;
    }

    public function getModerationStatus(): string
    {
        return $this->moderationStatus;
    }

    public function setModerationStatus(string $moderationStatus): static
    {
        $this->moderationStatus = $moderationStatus;

        return $this;
    }

    public function getModerationReason(): ?string
    {
        return $this->moderationReason;
    }

    public function setModerationReason(?string $moderationReason): static
    {
        $this->moderationReason = $moderationReason;

        return $this;
    }

    public function getModeratedAt(): ?\DateTimeImmutable
    {
        return $this->moderatedAt;
    }

    public function setModeratedAt(?\DateTimeImmutable $moderatedAt): static
    {
        $this->moderatedAt = $moderatedAt;

        return $this;
    }

    public function isVisibleOnFront(): bool
    {
        return $this->moderationStatus === 'approved';
    }

    public function hasInteractionFromUser(int $userId): bool
    {
        return $this->hasUpvoteFromUser($userId) || $this->hasDownvoteFromUser($userId);
    }

    public function hasUpvoteFromUser(int $userId): bool
    {
        return in_array($this->createUserVoteMarker($userId), $this->decodeVoteJson($this->upvotersJson), true);
    }

    public function hasDownvoteFromUser(int $userId): bool
    {
        return in_array($this->createUserVoteMarker($userId), $this->decodeVoteJson($this->downvotersJson), true);
    }

    public function toggleUpvoteForUser(int $userId): string
    {
        $marker = $this->createUserVoteMarker($userId);
        $upvotes = $this->decodeVoteJson($this->upvotersJson);
        $downvotes = $this->decodeVoteJson($this->downvotersJson);
        $hadUpvote = in_array($marker, $upvotes, true);
        $hadDownvote = in_array($marker, $downvotes, true);

        if ($hadUpvote) {
            $upvotes = $this->removeVoteMarker($upvotes, $marker);
            $this->upvotes = max(0, $this->upvotes - 1);
            $this->upvotersJson = $this->encodeVoteJson($upvotes);

            return 'removed';
        }

        $upvotes[] = $marker;
        $this->upvotes++;

        if ($hadDownvote) {
            $downvotes = $this->removeVoteMarker($downvotes, $marker);
        }

        $this->upvotersJson = $this->encodeVoteJson($upvotes);
        $this->downvotersJson = $this->encodeVoteJson($downvotes);

        return $hadDownvote ? 'switched' : 'added';
    }

    public function toggleDownvoteForUser(int $userId): string
    {
        $marker = $this->createUserVoteMarker($userId);
        $upvotes = $this->decodeVoteJson($this->upvotersJson);
        $downvotes = $this->decodeVoteJson($this->downvotersJson);
        $hadUpvote = in_array($marker, $upvotes, true);
        $hadDownvote = in_array($marker, $downvotes, true);

        if ($hadDownvote) {
            $downvotes = $this->removeVoteMarker($downvotes, $marker);
            $this->downvotersJson = $this->encodeVoteJson($downvotes);

            return 'removed';
        }

        $downvotes[] = $marker;

        if ($hadUpvote) {
            $upvotes = $this->removeVoteMarker($upvotes, $marker);
            $this->upvotes = max(0, $this->upvotes - 1);
        }

        $this->upvotersJson = $this->encodeVoteJson($upvotes);
        $this->downvotersJson = $this->encodeVoteJson($downvotes);

        return $hadUpvote ? 'switched' : 'added';
    }

    /**
     * @return list<string>
     */
    private function decodeVoteJson(?string $json): array
    {
        if ($json === null || trim($json) === '') {
            return [];
        }

        $decoded = json_decode($json, true);
        if (!is_array($decoded)) {
            return [];
        }

        $votes = [];
        foreach ($decoded as $value) {
            if (is_scalar($value)) {
                $votes[] = (string) $value;
            }
        }

        return $votes;
    }

    /**
     * @param list<string> $votes
     * @return list<string>
     */
    private function removeVoteMarker(array $votes, string $marker): array
    {
        return array_values(array_filter($votes, static fn (string $value): bool => $value !== $marker));
    }

    /**
     * @param list<string> $votes
     */
    private function encodeVoteJson(array $votes): string
    {
        $encoded = json_encode($votes, JSON_UNESCAPED_SLASHES);

        return is_string($encoded) ? $encoded : '[]';
    }

    private function createUserVoteMarker(int $userId): string
    {
        return 'user:' . $userId;
    }

}





