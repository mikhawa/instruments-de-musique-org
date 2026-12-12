<?php

declare(strict_types=1);

namespace App\Entity;

use App\Pricing\Vat;
use App\Repository\ProductRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\Validator\Constraints as Assert;
use Vich\UploaderBundle\Mapping\Attribute as Vich;

/**
 * Produit en vente, éventuellement lié à un instrument. Clé primaire : le slug.
 * Le prix est saisi HT, en centimes (int), jamais en float.
 */
#[ORM\Entity(repositoryClass: ProductRepository::class)]
#[ORM\Table(name: 'product')]
#[ORM\Index(name: 'idx_product_published', columns: ['is_published'])]
#[ORM\HasLifecycleCallbacks]
#[UniqueEntity('slug')]
#[Vich\Uploadable]
class Product implements \Stringable
{
    #[ORM\Id]
    #[ORM\Column(length: 150)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 150)]
    #[Assert\Regex(pattern: '/^[a-z0-9]+(?:-[a-z0-9]+)*$/', message: 'Le slug ne doit contenir que des minuscules, des chiffres et des tirets simples.')]
    private ?string $slug = null;

    #[ORM\ManyToOne(targetEntity: Instrument::class, inversedBy: 'products')]
    #[ORM\JoinColumn(name: 'instrument_slug', referencedColumnName: 'slug', nullable: true, onDelete: 'SET NULL')]
    private ?Instrument $instrument = null;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    private ?string $name = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $description = null;

    #[ORM\Column(options: ['unsigned' => true])]
    #[Assert\NotNull]
    #[Assert\Positive]
    private ?int $priceExclVatInCents = null;

    /** Taux de TVA en points de base (2100 = 21 %), limité aux taux belges. */
    #[ORM\Column(type: 'smallint', options: ['unsigned' => true, 'default' => 2100])]
    #[Assert\Choice(choices: [0, 600, 1200, 2100])]
    private int $vatRateBasisPoints = 2100;

    #[ORM\Column(options: ['unsigned' => true, 'default' => 0])]
    #[Assert\PositiveOrZero]
    private int $stock = 0;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $imageFilename = null;

    #[Vich\UploadableField(mapping: 'products', fileNameProperty: 'imageFilename')]
    #[Assert\Image(
        maxSize: '5M',
        mimeTypes: ['image/jpeg', 'image/png', 'image/webp'],
        maxPixels: 25_000_000,
        maxPixelsMessage: 'L\'image est trop grande ({{ pixels }} pixels) : {{ max_pixels }} pixels au maximum.',
    )]
    private ?File $imageFile = null;

    #[ORM\Column(options: ['default' => false])]
    private bool $isPublished = false;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column]
    private \DateTimeImmutable $updatedAt;

    public function __construct()
    {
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
            throw new \LogicException('Le slug d\'un produit ne peut pas être modifié.');
        }
        $this->slug = $slug;

        return $this;
    }

    public function getInstrument(): ?Instrument
    {
        return $this->instrument;
    }

    public function setInstrument(?Instrument $instrument): static
    {
        $this->instrument = $instrument;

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

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function getPriceExclVatInCents(): ?int
    {
        return $this->priceExclVatInCents;
    }

    public function setPriceExclVatInCents(int $priceExclVatInCents): static
    {
        $this->priceExclVatInCents = $priceExclVatInCents;

        return $this;
    }

    public function getVatRateBasisPoints(): int
    {
        return $this->vatRateBasisPoints;
    }

    public function setVatRateBasisPoints(int $vatRateBasisPoints): static
    {
        $this->vatRateBasisPoints = $vatRateBasisPoints;

        return $this;
    }

    /**
     * TVA unitaire (non stockée), pour une quantité de 1.
     */
    public function getUnitVatInCents(): int
    {
        return Vat::amount((int) $this->priceExclVatInCents, $this->vatRateBasisPoints);
    }

    /**
     * Prix TTC affiché au catalogue (non stocké), pour une quantité de 1.
     */
    public function getPriceInclVatInCents(): int
    {
        return (int) $this->priceExclVatInCents + $this->getUnitVatInCents();
    }

    public function getStock(): int
    {
        return $this->stock;
    }

    public function setStock(int $stock): static
    {
        $this->stock = $stock;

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
}
