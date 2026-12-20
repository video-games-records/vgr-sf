<?php

declare(strict_types=1);

namespace App\BoundedContext\VideoGamesRecords\Core\Domain\Entity;

use A2lix\TranslationFormBundle\Helper\OneLocaleInterface;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Table(name:'vgr_country_translation')]
#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'country_translation_unique', columns: ['translatable_id', 'locale'])]
class CountryTranslation implements OneLocaleInterface
{
    #[ORM\Id, ORM\Column, ORM\GeneratedValue]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Country::class, inversedBy: 'translations')]
    #[ORM\JoinColumn(name: 'translatable_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private Country $translatable;

    #[ORM\Column(length: 5)]
    private string $locale;

    #[Assert\Length(max: 255)]
    #[ORM\Column(length: 255, nullable: false)]
    private string $name = '';

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTranslatable(): Country
    {
        return $this->translatable;
    }

    public function setTranslatable(Country $translatable): static
    {
        $this->translatable = $translatable;
        return $this;
    }

    public function getLocale(): string
    {
        return $this->locale;
    }

    public function setLocale(string $locale): static
    {
        $this->locale = $locale;
        return $this;
    }

    public function setName(string $name): static
    {
        $this->name = $name;
        return $this;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function isEmpty(): bool
    {
        return empty($this->name);
    }
}
