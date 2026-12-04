<?php

declare(strict_types=1);

namespace App\Entity\Embeddable;

use App\Entity\Address;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Copie immuable d'une adresse, figée dans la commande (préfixes shipping_ et billing_).
 */
#[ORM\Embeddable]
final class AddressSnapshot
{
    public function __construct(
        #[ORM\Column(length: 100)]
        #[Assert\NotBlank]
        #[Assert\Length(max: 100)]
        private readonly string $firstName,
        #[ORM\Column(length: 100)]
        #[Assert\Length(max: 100)]
        private readonly string $lastName,
        #[ORM\Column(length: 150, nullable: true)]
        #[Assert\Length(max: 150)]
        private readonly ?string $company,
        #[ORM\Column(length: 255)]
        #[Assert\Length(max: 255)]
        private readonly string $line1,
        #[ORM\Column(length: 255, nullable: true)]
        #[Assert\Length(max: 255)]
        private readonly ?string $line2,
        #[ORM\Column(length: 20)]
        #[Assert\Length(max: 20)]
        private readonly string $postalCode,
        #[ORM\Column(length: 100)]
        #[Assert\Length(max: 100)]
        private readonly string $city,
        #[ORM\Column(length: 2, options: ['fixed' => true])]
        #[Assert\Country]
        private readonly string $countryCode,
        #[ORM\Column(length: 30, nullable: true)]
        #[Assert\Length(max: 30)]
        private readonly ?string $phone,
    ) {
    }

    public static function fromAddress(Address $address): self
    {
        return new self(
            (string) $address->getFirstName(),
            (string) $address->getLastName(),
            $address->getCompany(),
            (string) $address->getLine1(),
            $address->getLine2(),
            (string) $address->getPostalCode(),
            (string) $address->getCity(),
            (string) $address->getCountryCode(),
            $address->getPhone(),
        );
    }

    /**
     * Version anonymisée (RGPD) : seul le pays est conservé (donnée non personnelle).
     */
    public static function anonymized(string $countryCode): self
    {
        return new self('Anonyme', '', null, '', null, '', '', $countryCode, null);
    }

    public function getFirstName(): string
    {
        return $this->firstName;
    }

    public function getLastName(): string
    {
        return $this->lastName;
    }

    public function getCompany(): ?string
    {
        return $this->company;
    }

    public function getLine1(): string
    {
        return $this->line1;
    }

    public function getLine2(): ?string
    {
        return $this->line2;
    }

    public function getPostalCode(): string
    {
        return $this->postalCode;
    }

    public function getCity(): string
    {
        return $this->city;
    }

    public function getCountryCode(): string
    {
        return $this->countryCode;
    }

    public function getPhone(): ?string
    {
        return $this->phone;
    }
}
