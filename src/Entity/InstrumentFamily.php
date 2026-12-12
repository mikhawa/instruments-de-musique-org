<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\InstrumentFamilyRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\Validator\Constraints as Assert;
use Vich\UploaderBundle\Mapping\Attribute as Vich;

/**
 * Famille d'instruments (cordes, vents, percussions…). Clé primaire : le slug.
 */
#[ORM\Entity(repositoryClass: InstrumentFamilyRepository::class)]
#[ORM\Table(name: 'instrument_family')]
#[ORM\Index(name: 'idx_family_published_position', columns: ['is_published', 'position'])]
#[ORM\HasLifecycleCallbacks]
#[UniqueEntity('slug')]
#[Vich\Uploadable]
class InstrumentFamily implements \Stringable
{
    #[ORM\Id]
    #[ORM\Column(length: 150)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 150)]
    #[Assert\Regex(pattern: '/^[a-z0-9]+(?:-[a-z0-9]+)*$/', message: 'Le slug ne doit contenir que des minuscules, des chiffres et des tirets simples.')]
    private ?string $slug = null;

    #[ORM\Column(length: 150)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 150)]
    private ?string $name = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $presentation = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $imageFilename = null;

    #[Vich\UploadableField(mapping: 'families', fileNameProperty: 'imageFilename')]
    #[Assert\Image(
        maxSize: '5M',
        mimeTypes: ['image/jpeg', 'image/png', 'image/webp'],
        maxPixels: 25_000_000,
        maxPixelsMessage: 'L\'image est trop grande ({{ pixels }} pixels) : {{ max_pixels }} pixels au maximum.',
    )]
    private ?File $imageFile = null;

    #[ORM\Column(options: ['default' => 0])]
    #[Assert\PositiveOrZero]
    private int $position = 0;

    #[ORM\Column(options: ['default' => false])]
    private bool $isPublished = false;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column]
    private \DateTimeImmutable $updatedAt;

    /** @var Collection<int, Instrument> */
    #[ORM\OneToMany(targetEntity: Instrument::class, mappedBy: 'family')]
    #[ORM\OrderBy(['position' => 'ASC'])]
    private Collection $instruments;

    public function __construct()
    {
        $this->instruments = new ArrayCollection();
        $this->createdAt = new \DateTimeImmutable();
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function __toString(): string
    {
        return $this->name ?? '';
    }

    public function getSlug(): ?string
    {
        return $this->slug;
    }

    /**
     * Slug à usage unique : refuse de remplacer une valeur déjà définie.
     */
    public function setSlug(string $slug): static
    {
        if (null !== $this->slug && $this->slug !== $slug) {
            throw new \LogicException('Le slug d\'une famille ne peut pas être modifié.');
        }
        $this->slug = $slug;

        return $this;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function getPresentation(): ?string
    {
        return $this->presentation;
    }

    public function setPresentation(?string $presentation): static
    {
        $this->presentation = $presentation;

        return $this;
    }

    public function getImageFilename(): ?string
    {
        return $this->imageFilename;
    }

    public function setImageFilename(?string $imageFilename): static
    {
        $this->imageFilename = $imageFilename;

        return $this;
    }

    public function getImageFile(): ?File
    {
        return $this->imageFile;
    }

    /**
     * Met à jour updatedAt : sans changement d'un champ mappé, Doctrine ne déclencherait pas l'upload Vich.
     */
    public function setImageFile(?File $imageFile): static
    {
        $this->imageFile = $imageFile;
        if (null !== $imageFile) {
            $this->updatedAt = new \DateTimeImmutable();
        }

        return $this;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function setPosition(int $position): static
    {
        $this->position = $position;

        return $this;
    }

    public function isPublished(): bool
    {
        return $this->isPublished;
    }

    public function setIsPublished(bool $isPublished): static
    {
        $this->isPublished = $isPublished;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    #[ORM\PreUpdate]
    public function touch(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }

    /**
     * @return Collection<int, Instrument>
     */
    public function getInstruments(): Collection
    {
        return $this->instruments;
    }
}
