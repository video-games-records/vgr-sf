<?php

declare(strict_types=1);

namespace App\BoundedContext\VideoGamesRecords\Core\Domain\Entity;

use App\BoundedContext\VideoGamesRecords\Core\Infrastructure\Doctrine\Repository\PlayerConsoleRepository;
use Doctrine\ORM\Mapping as ORM;
use Gedmo\Timestampable\Traits\TimestampableEntity;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * A console owned by a player. Purely informative: no link with the scores nor the proofs.
 */
#[ORM\Table(name:'vgr_player_console')]
#[ORM\UniqueConstraint(name: 'uniq_player_console', columns: ['player_id', 'platform_id'])]
#[ORM\Entity(repositoryClass: PlayerConsoleRepository::class)]
class PlayerConsole
{
    use TimestampableEntity;

    #[ORM\Id, ORM\Column, ORM\GeneratedValue]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Player::class)]
    #[ORM\JoinColumn(name:'player_id', referencedColumnName:'id', nullable:false, onDelete:'CASCADE')]
    private Player $player;

    #[Assert\NotNull]
    #[ORM\ManyToOne(targetEntity: Platform::class)]
    #[ORM\JoinColumn(name:'platform_id', referencedColumnName:'id', nullable:false)]
    private Platform $platform;

    /** 1 = favorite */
    #[ORM\Column(nullable: false)]
    private int $position = 1;

    #[Assert\Length(max: 255)]
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $comment = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $picture = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function setPlayer(Player $player): static
    {
        $this->player = $player;
        return $this;
    }

    public function getPlayer(): Player
    {
        return $this->player;
    }

    public function setPlatform(Platform $platform): static
    {
        $this->platform = $platform;
        return $this;
    }

    public function getPlatform(): Platform
    {
        return $this->platform;
    }

    public function setPosition(int $position): static
    {
        $this->position = $position;
        return $this;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function setComment(?string $comment): static
    {
        $this->comment = $comment;
        return $this;
    }

    public function getComment(): ?string
    {
        return $this->comment;
    }

    public function setPicture(?string $picture): static
    {
        $this->picture = $picture;
        return $this;
    }

    public function getPicture(): ?string
    {
        return $this->picture;
    }
}
