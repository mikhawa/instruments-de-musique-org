<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\Address;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Données du formulaire d'adresse (non `readonly` : hydraté par le composant Form).
 * Mêmes contraintes que l'entité `Address`.
 */
final class AddressData
{
    #[Assert\Length(max: 50)]
    public ?string $label = null;

    #[Assert\NotBlank(message: 'Veuillez saisir le prénom.')]
    #[Assert\Length(max: 100)]
    public ?string $firstName = null;

    #[Assert\NotBlank(message: 'Veuillez saisir le nom.')]
    #[Assert\Length(max: 100)]
    public ?string $lastName = null;

    #[Assert\Length(max: 150)]
    public ?string $company = null;

    #[Assert\NotBlank(message: 'Veuillez saisir l\'adresse.')]
    #[Assert\Length(max: 255)]
    public ?string $line1 = null;

    #[Assert\Length(max: 255)]
    public ?string $line2 = null;

    #[Assert\NotBlank(message: 'Veuillez saisir le code postal.')]
    #[Assert\Length(max: 20)]
    public ?string $postalCode = null;

    #[Assert\NotBlank(message: 'Veuillez saisir la ville.')]
    #[Assert\Length(max: 100)]
    public ?string $city = null;

    #[Assert\NotBlank(message: 'Veuillez choisir un pays.')]
    #[Assert\Country(message: 'Ce pays n\'est pas valide.')]
    public ?string $countryCode = null;

    #[Assert\Length(max: 30)]
    public ?string $phone = null;

    public static function fromAddress(Address $address): self
    {
        $data = new self();
        $data->label = $address->getLabel();
        $data->firstName = $address->getFirstName();
        $data->lastName = $address->getLastName();
        $data->company = $address->getCompany();
        $data->line1 = $address->getLine1();
        $data->line2 = $address->getLine2();
        $data->postalCode = $address->getPostalCode();
        $data->city = $address->getCity();
        $data->countryCode = $address->getCountryCode();
        $data->phone = $address->getPhone();

        return $data;
    }
}
