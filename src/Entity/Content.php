<?php

namespace App\Entity;

use App\Repository\ContentRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: ContentRepository::class)]
#[ORM\Table(name: 'content')]
class Content
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private int $id;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank(message: 'Please enter a title.')]
    #[Assert\Length(min: 3, max: 255, minMessage: 'The title must be at least {{ limit }} characters long.', maxMessage: 'The title cannot be longer than {{ limit }} characters.')]
    private string $title;

    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\NotBlank(message: 'Please add a description.')]
    #[Assert\Length(min: 10, max: 255, minMessage: 'The description must be at least {{ limit }} characters long.', maxMessage: 'The description cannot be longer than {{ limit }} characters.')]
    private ?string $description = null;

    #[ORM\Column(length: 50)]
    #[Assert\NotBlank(message: 'Please choose a content type.')]
    #[Assert\Choice(choices: ['Article', 'Video', 'Podcast'], message: 'Choose Article, Video, or Podcast.')]
    private string $type;

    #[ORM\Column(name: 'source_url', length: 400, nullable: true)]
    #[Assert\Url(message: 'Please enter a valid source URL.')]
    private ?string $sourceUrl = null;

    #[ORM\Column(length: 100, nullable: true)]
    #[Assert\NotBlank(message: 'Please enter a category.')]
    #[Assert\Length(max: 100, maxMessage: 'The category cannot be longer than {{ limit }} characters.')]
    private ?string $category = null;

    #[ORM\Column(name: 'created_at')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'image_url', length: 2048, nullable: true)]
    #[Assert\Url(message: 'Please enter a valid image URL.')]
    private ?string $imageUrl = null;

    #[ORM\Column(name: 'ai_summary', type: Types::TEXT, nullable: true)]
    private ?string $aiSummary = null;

    #[ORM\Column(name: 'ai_takeaways_json', type: Types::TEXT, nullable: true)]
    private ?string $aiTakeawaysJson = null;

    #[ORM\Column(name: 'embedding_json', type: Types::TEXT, nullable: true)]
    private ?string $embeddingJson = null;

    #[ORM\Column(name: 'ai_summary_updated_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $aiSummaryUpdatedAt = null;

    #[ORM\Column]
    private int $upvotes = 0;

    #[ORM\Column]
    private int $downvotes = 0;

    #[ORM\Column(name: 'upvoters_json', type: Types::TEXT, nullable: true)]
    private ?string $upvotersJson = null;

    #[ORM\Column(name: 'downvoters_json', type: Types::TEXT, nullable: true)]
    private ?string $downvotersJson = null;

    /**
     * @var Collection<int, Comment>
     */
    #[ORM\OneToMany(mappedBy: 'content', targetEntity: Comment::class)]
    private Collection $comments;

    public function __construct()
    {
        $this->comments = new ArrayCollection();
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

    public function setTitle(string $title): static
    {
        $this->title = $title;

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function getType(): ?string
    {
        return isset($this->type) ? $this->type : null;
    }

    public function setType(string $type): static
    {
        $this->type = $type;

        return $this;
    }

    public function getSourceUrl(): ?string
    {
        return $this->sourceUrl;
    }

    public function setSourceUrl(?string $sourceUrl): static
    {
        $this->sourceUrl = $sourceUrl;

        return $this;
    }

    public function getCategory(): ?string
    {
        return $this->category;
    }

    public function setCategory(?string $category): static
    {
        $this->category = $category;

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

    public function getImageUrl(): ?string
    {
        return $this->imageUrl;
    }

    public function setImageUrl(?string $imageUrl): static
    {
        $this->imageUrl = $imageUrl;

        return $this;
    }

    public function getAiSummary(): ?string
    {
        return $this->aiSummary;
    }

    public function setAiSummary(?string $aiSummary): static
    {
        $normalized = trim((string) $aiSummary);
        $this->aiSummary = $normalized !== '' ? mb_substr($normalized, 0, 1000) : null;

        return $this;
    }

    public function getAiTakeawaysJson(): ?string
    {
        return $this->aiTakeawaysJson;
    }

    public function setAiTakeawaysJson(?string $aiTakeawaysJson): static
    {
        $this->aiTakeawaysJson = $aiTakeawaysJson;

        return $this;
    }

    /**
     * @return list<string>
     */
    public function getAiTakeaways(): array
    {
        if ($this->aiTakeawaysJson === null || trim($this->aiTakeawaysJson) === '') {
            return [];
        }

        $decoded = json_decode($this->aiTakeawaysJson, true);
        if (!is_array($decoded)) {
            return [];
        }

        $takeaways = [];
        foreach ($decoded as $value) {
            if (!is_scalar($value)) {
                continue;
            }

            $normalized = trim((string) $value);
            if ($normalized === '') {
                continue;
            }

            $takeaways[] = mb_substr($normalized, 0, 180);
        }

        return array_values(array_unique($takeaways));
    }

    /**
     * @param list<string> $takeaways
     */
    public function setAiTakeaways(array $takeaways): static
    {
        $normalized = [];
        foreach ($takeaways as $takeaway) {
            $value = trim((string) $takeaway);
            if ($value === '') {
                continue;
            }

            $normalized[] = mb_substr($value, 0, 180);
        }

        $normalized = array_values(array_unique($normalized));
        $encoded = $normalized === [] ? null : json_encode(array_slice($normalized, 0, 6), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $this->aiTakeawaysJson = is_string($encoded) ? $encoded : null;

        return $this;
    }

    public function getEmbeddingJson(): ?string
    {
        return $this->embeddingJson;
    }

    public function setEmbeddingJson(?string $embeddingJson): static
    {
        $this->embeddingJson = $embeddingJson;

        return $this;
    }

    /**
     * @return list<float>
     */
    public function getEmbedding(): array
    {
        if ($this->embeddingJson === null || trim($this->embeddingJson) === '') {
            return [];
        }

        $decoded = json_decode($this->embeddingJson, true);
        if (!is_array($decoded)) {
            return [];
        }

        $embedding = [];
        foreach ($decoded as $value) {
            if (is_numeric($value)) {
                $embedding[] = (float) $value;
            }
        }

        return $embedding;
    }

    /**
     * @param list<float> $embedding
     */
    public function setEmbedding(array $embedding): static
    {
        if ($embedding === []) {
            $this->embeddingJson = null;

            return $this;
        }

        $normalized = [];
        foreach ($embedding as $value) {
            $normalized[] = round($value, 6);
        }

        $encoded = json_encode($normalized, JSON_UNESCAPED_SLASHES);
        $this->embeddingJson = is_string($encoded) ? $encoded : null;

        return $this;
    }

    public function getAiSummaryUpdatedAt(): ?\DateTimeImmutable
    {
        return $this->aiSummaryUpdatedAt;
    }

    public function setAiSummaryUpdatedAt(?\DateTimeImmutable $aiSummaryUpdatedAt): static
    {
        $this->aiSummaryUpdatedAt = $aiSummaryUpdatedAt;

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

    public function getDownvotes(): ?int
    {
        return $this->downvotes;
    }

    public function setDownvotes(int $downvotes): static
    {
        $this->downvotes = $downvotes;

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

    public function getScore(): int
    {
        return $this->upvotes - $this->downvotes;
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
            $this->downvotes = max(0, $this->downvotes - 1);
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
            $this->downvotes = max(0, $this->downvotes - 1);
            $this->downvotersJson = $this->encodeVoteJson($downvotes);

            return 'removed';
        }

        $downvotes[] = $marker;
        $this->downvotes++;

        if ($hadUpvote) {
            $upvotes = $this->removeVoteMarker($upvotes, $marker);
            $this->upvotes = max(0, $this->upvotes - 1);
        }

        $this->upvotersJson = $this->encodeVoteJson($upvotes);
        $this->downvotersJson = $this->encodeVoteJson($downvotes);

        return $hadUpvote ? 'switched' : 'added';
    }

    /**
     * @return Collection<int, Comment>
     */
    public function getComments(): Collection
    {
        return $this->comments;
    }

    public function addComment(Comment $comment): static
    {
        if (!$this->comments->contains($comment)) {
            $this->comments->add($comment);
            $comment->setContent($this);
        }

        return $this;
    }

    public function removeComment(Comment $comment): static
    {
        if ($this->comments->removeElement($comment)) {
            // set the owning side to null (unless already changed)
            if ($comment->getContent() === $this) {
                $comment->setContent(null);
            }
        }

        return $this;
    }

    private function createUserVoteMarker(int $userId): string
    {
        return 'user:' . $userId;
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

}





