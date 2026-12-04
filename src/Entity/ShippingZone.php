<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\ShippingZoneRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Zone de livraison : un ensemble de pays et sa grille de tarifs de port.
 */
#[ORM\Entity(repositoryClass: ShippingZoneRepository::class)]
#[ORM\Table(name: 'shipping_zone')]
#[UniqueEntity('name')]
class ShippingZone implements \Stringable
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 100, unique: true)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    private ?string $name = null;

    #[ORM\Column(options: ['default' => 0])]
    #[Assert\PositiveOrZero]
    private int $position = 0;

    /** @var Collection<int, ShippingZoneCountry> */
    #[ORM\OneToMany(targetEntity: ShippingZoneCountry::class, mappedBy: 'zone', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[Assert\Valid]
    private Collection $countries;

    /** @var Collection<int, ShippingRate> */
    #[ORM\OneToMany(targetEntity: ShippingRate::class, mappedBy: 'zone', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['minItemsTotalExclVatInCents' => 'ASC'])]
    #[Assert\Valid]
    #[Assert\Count(min: 1)]
    private Collection $rates;

    public function __construct()
    {
        $this->countries = new ArrayCollection();
        $this->rates = new ArrayCollection();
    }

    public function __toString(): string
    {
        return $this->name ?? '';
    }

    public function getId(): ?int
    {
        return $this->id;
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

    public function getPosition(): int
    {
        return $this->position;
    }

    public function setPosition(int $position): static
    {
        $this->position = $position;

        return $this;
    }

    /**
     * @return Collection<int, ShippingZoneCountry>
     */
    public function getCountries(): Collection
    {
        return $this->countries;
    }

    public function addCountry(ShippingZoneCountry $country): static
    {
        if (!$this->countries->contains($country)) {
            $this->countries->add($country);
            $country->setZone($this);
        }

        return $this;
    }

    public function removeCountry(ShippingZoneCountry $country): static
    {
        $this->countries->removeElement($country);

        return $this;
    }

    /**
     * @return Collection<int, ShippingRate>
     */
    public function getRates(): Collection
    {
        return $this->rates;
    }

    public function addRate(ShippingRate $rate): static
    {
        if (!$this->rates->contains($rate)) {
            $this->rates->add($rate);
            $rate->setZone($this);
        }

        return $this;
    }

    public function removeRate(ShippingRate $rate): static
    {
        $this->rates->removeElement($rate);

        return $this;
    }

    /**
     * Un tarif au seuil 0 est obligatoire (tout panier a un prix de port) et les seuils sont uniques.
     */
    #[Assert\Callback]
    public function validateRates(ExecutionContextInterface $context): void
    {
        $thresholds = [];
        foreach ($this->rates as $rate) {
            $threshold = $rate->getMinItemsTotalExclVatInCents();
            if (isset($thresholds[$threshold])) {
                $context->buildViolation('Deux tarifs ne peuvent pas avoir le même seuil.')
                    ->atPath('rates')
                    ->addViolation();

                return;
            }
            $thresholds[$threshold] = true;
        }

        if ($this->rates->count() > 0 && !isset($thresholds[0])) {
            $context->buildViolation('Un tarif au seuil 0 est obligatoire.')
                ->atPath('rates')
                ->addViolation();
        }
    }
}
