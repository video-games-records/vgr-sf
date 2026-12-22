<?php

declare(strict_types=1);

namespace App\BoundedContext\Twitch\Domain\Entity;

use App\BoundedContext\Twitch\Infrastructure\Doctrine\Repository\StreamRepository;
use DateTime;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Table(name: 'pnt_stream')]
#[ORM\Index(name: 'idx_stream_last_seen_at', columns: ['last_seen_at'])]
#[ORM\Entity(repositoryClass: StreamRepository::class)]
class Stream
{
    /** A stream seen by the synchronization within this delay is live. */
    public const int LIVE_WINDOW_MINUTES = 10;

    #[ORM\Id, ORM\Column, ORM\GeneratedValue]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Game::class)]
    #[ORM\JoinColumn(name: 'game_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private Game $game;

    #[ORM\ManyToOne(targetEntity: Channel::class)]
    #[ORM\JoinColumn(name: 'channel_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private Channel $channel;

    #[ORM\Column(length: 20, unique: true)]
    private string $externalId;

    #[ORM\Column(type: 'datetime', nullable: true)]
    private ?DateTime $startedAt = null;

    /** Last time the synchronization saw this stream live. */
    #[ORM\Column(type: 'datetime', nullable: true)]
    private ?DateTime $lastSeenAt = null;

    #[ORM\Column(length: 255)]
    private string $title;

    #[ORM\Column(length: 50, nullable: true)]
    private ?string $type = null;

    #[ORM\Column]
    private int $viewerCount = 0;

    #[ORM\Column(length: 10)]
    private string $language;

    /** @var list<string> */
    #[ORM\Column(type: 'json')]
    private array $tags = [];

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getGame(): Game
    {
        return $this->game;
    }

    public function setGame(Game $game): static
    {
        $this->game = $game;
        return $this;
    }

    public function getChannel(): Channel
    {
        return $this->channel;
    }

    public function setChannel(Channel $channel): static
    {
        $this->channel = $channel;
        return $this;
    }

    public function getExternalId(): string
    {
        return $this->externalId;
    }

    public function setExternalId(string $externalId): static
    {
        $this->externalId = $externalId;
        return $this;
    }

    public function getStartedAt(): ?DateTime
    {
        return $this->startedAt;
    }

    public function setStartedAt(?DateTime $startedAt): static
    {
        $this->startedAt = $startedAt;
        return $this;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function setTitle(string $title): static
    {
        $this->title = $title;
        return $this;
    }

    public function getType(): ?string
    {
        return $this->type;
    }

    public function setType(?string $type): static
    {
        $this->type = $type;
        return $this;
    }

    public function getViewerCount(): int
    {
        return $this->viewerCount;
    }

    public function setViewerCount(int $viewerCount): static
    {
        $this->viewerCount = $viewerCount;
        return $this;
    }

    public function getLanguage(): string
    {
        return $this->language;
    }

    public function setLanguage(string $language): static
    {
        $this->language = $language;
        return $this;
    }

    /**
     * @return list<string>
     */
    public function getTags(): array
    {
        return $this->tags;
    }

    /**
     * @param list<string> $tags
     */
    public function setTags(array $tags): static
    {
        $this->tags = $tags;
        return $this;
    }

    public function getLastSeenAt(): ?DateTime
    {
        return $this->lastSeenAt;
    }

    public function setLastSeenAt(?DateTime $lastSeenAt): static
    {
        $this->lastSeenAt = $lastSeenAt;
        return $this;
    }
}
