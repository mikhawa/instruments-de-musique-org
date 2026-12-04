<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\ShippingZoneCountryRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Pays rattaché à une zone de livraison. Clé primaire = code ISO : un pays n'appartient qu'à une zone.
 */
#[ORM\Entity(repositoryClass: ShippingZoneCountryRepository::class)]
#[ORM\Table(name: 'shipping_zone_country')]
#[UniqueEntity('countryCode', message: 'Ce pays appartient déjà à une zone.')]
class ShippingZoneCountry
{
    #[ORM\Id]
    #[ORM\Column(length: 2, options: ['fixed' => true])]
    #[Assert\NotBlank]
    #[Assert\Country]
    private ?string $countryCode = null;

    #[ORM\ManyToOne(targetEntity: ShippingZone::class, inversedBy: 'countries')]
    #[ORM\JoinColumn(name: 'zone_id', nullable: false, onDelete: 'CASCADE')]
    #[Assert\NotNull]
    private ?ShippingZone $zone = null;

    public function getCountryCode(): ?string
    {
        return $this->countryCode;
    }

    public function setCountryCode(string $countryCode): static
    {
        $this->countryCode = strtoupper($countryCode);

        return $this;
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
}
