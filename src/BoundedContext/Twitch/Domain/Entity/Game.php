<?php

declare(strict_types=1);

namespace App\BoundedContext\Twitch\Domain\Entity;

use App\BoundedContext\Twitch\Infrastructure\Doctrine\Repository\GameRepository;
use DateTime;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * A Twitch category (game) as returned by the Twitch API.
 *
 * Every stream has a game. A stream without a category (empty game_id and game_name in the API)
 * is not stored, rather than being linked to a Game with empty values.
 */
#[ORM\Table(name: 'pnt_game')]
#[ORM\Entity(repositoryClass: GameRepository::class)]
class Game
{
    #[ORM\Id, ORM\Column, ORM\GeneratedValue]
    private ?int $id = null;

    #[Assert\NotBlank(normalizer: 'trim')]
    #[Assert\Length(max: 20)]
    #[ORM\Column(length: 20, unique: true)]
    private string $externalId;

    #[Assert\NotBlank(normalizer: 'trim')]
    #[Assert\Length(max: 255)]
    #[ORM\Column(length: 255)]
    private string $name;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $picture = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $url = null;

    #[ORM\Column(type: 'datetime')]
    private DateTime $lastStreamAt;

    public function __toString(): string
    {
        return sprintf('%s [%s]', $this->name, $this->id);
    }

    public function getId(): ?int
    {
        return $this->id;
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

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;
        return $this;
    }

    public function getPicture(): ?string
    {
        return $this->picture;
    }

    public function setPicture(?string $picture): static
    {
        $this->picture = $picture;
        return $this;
    }

    public function getUrl(): ?string
    {
        return $this->url;
    }

    public function setUrl(?string $url): static
    {
        $this->url = $url;
        return $this;
    }

    public function getLastStreamAt(): DateTime
    {
        return $this->lastStreamAt;
    }

    public function setLastStreamAt(DateTime $lastStreamAt): static
    {
        $this->lastStreamAt = $lastStreamAt;
        return $this;
    }
}
