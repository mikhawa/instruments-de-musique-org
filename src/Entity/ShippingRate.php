<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\ShippingRateRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Tarif de port d'une zone : prix HT applicable à partir d'un seuil de montant HT des lignes.
 */
#[ORM\Entity(repositoryClass: ShippingRateRepository::class)]
#[ORM\Table(name: 'shipping_rate')]
#[ORM\UniqueConstraint(name: 'uniq_shipping_rate_zone_min', columns: ['zone_id', 'min_items_total_excl_vat_in_cents'])]
class ShippingRate
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: ShippingZone::class, inversedBy: 'rates')]
    #[ORM\JoinColumn(name: 'zone_id', nullable: false, onDelete: 'CASCADE')]
    #[Assert\NotNull]
    private ?ShippingZone $zone = null;

    #[ORM\Column(options: ['unsigned' => true, 'default' => 0])]
    #[Assert\PositiveOrZero]
    private int $minItemsTotalExclVatInCents = 0;

    /** 0 = port offert. */
    #[ORM\Column(options: ['unsigned' => true])]
    #[Assert\NotNull]
    #[Assert\PositiveOrZero]
    private ?int $priceExclVatInCents = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getZone(): ?ShippingZone
    {
        return $this->zone;
    }

    public function setZone(?ShippingZone $zone): static
    {
        $this->zone = $zone;

        return $this;
    }

    public function getMinItemsTotalExclVatInCents(): int
    {
        return $this->minItemsTotalExclVatInCents;
    }

    public function setMinItemsTotalExclVatInCents(int $minItemsTotalExclVatInCents): static
    {
        $this->minItemsTotalExclVatInCents = $minItemsTotalExclVatInCents;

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
}
