<?php

declare(strict_types=1);

namespace App\BoundedContext\Partner\Domain\Entity;

use App\BoundedContext\Partner\Domain\ValueObject\PartnerStatus;
use App\BoundedContext\Partner\Infrastructure\Doctrine\Repository\PartnerRepository;
use App\SharedKernel\Domain\Entity\TimestampableTrait;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Table(name: 'pnp_partner')]
#[ORM\Entity(repositoryClass: PartnerRepository::class)]
#[ORM\HasLifecycleCallbacks]
class Partner
{
    use TimestampableTrait;

    #[ORM\Id, ORM\Column, ORM\GeneratedValue]
    private ?int $id = null;

    #[Assert\NotBlank]
    #[Assert\Length(max: 50)]
    #[ORM\Column(length: 50)]
    private string $name;

    #[ORM\Column(length: 30, enumType: PartnerStatus::class)]
    private PartnerStatus $status = PartnerStatus::ACTIVE;

    #[Assert\Length(max: 255)]
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $comment = null;

    #[Assert\NotBlank]
    #[Assert\Url]
    #[Assert\Length(max: 255)]
    #[ORM\Column(length: 255)]
    private string $url;

    #[Assert\Length(max: 255)]
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $contact = null;

    #[Assert\Length(max: 255)]
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $description = null;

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

    public function getStatus(): PartnerStatus
    {
        return $this->status;
    }

    public function setStatus(PartnerStatus $status): static
    {
        $this->status = $status;
        return $this;
    }

    public function getComment(): ?string
    {
        return $this->comment;
    }

    public function setComment(?string $comment): static
    {
        $this->comment = $comment;
        return $this;
    }

    public function getUrl(): string
    {
        return $this->url;
    }

    public function setUrl(string $url): static
    {
        $this->url = $url;
        return $this;
    }

    public function getContact(): ?string
    {
        return $this->contact;
    }

    public function setContact(?string $contact): static
    {
        $this->contact = $contact;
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
}
