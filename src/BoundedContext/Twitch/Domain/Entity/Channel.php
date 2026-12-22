<?php

declare(strict_types=1);

namespace App\BoundedContext\Twitch\Domain\Entity;

use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\Player;
use App\BoundedContext\Twitch\Infrastructure\Doctrine\Repository\ChannelRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Table(name: 'pnt_channel')]
#[ORM\Entity(repositoryClass: ChannelRepository::class)]
class Channel
{
    #[ORM\Id, ORM\Column, ORM\GeneratedValue]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    private string $name;

    #[ORM\Column(length: 255, unique: true)]
    private string $username;

    #[ORM\Column]
    private bool $isCommunity = false;

    /** Inactive channels (e.g. not respecting the rules) are not synchronized. */
    #[ORM\Column(options: ['default' => true])]
    private bool $isActive = true;

    /** The player who declared this channel on their profile, if any. */
    #[ORM\OneToOne(targetEntity: Player::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Player $player = null;

    public function __toString(): string
    {
        return sprintf('%s [%s]', $this->name, $this->id);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;
        return $this;
    }

    public function getUsername(): string
    {
        return $this->username;
    }

    public function setUsername(string $username): static
    {
        $this->username = $username;
        return $this;
    }

    public function isCommunity(): bool
    {
        return $this->isCommunity;
    }

    public function setIsCommunity(bool $isCommunity): static
    {
        $this->isCommunity = $isCommunity;
        return $this;
    }

    public function isActive(): bool
    {
        return $this->isActive;
    }

    public function setIsActive(bool $isActive): static
    {
        $this->isActive = $isActive;
        return $this;
    }

    public function getPlayer(): ?Player
    {
        return $this->player;
    }

    public function setPlayer(?Player $player): static
    {
        $this->player = $player;
        return $this;
    }
}
