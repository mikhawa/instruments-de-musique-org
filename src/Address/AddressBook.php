<?php

declare(strict_types=1);

namespace App\Address;

use App\Dto\AddressData;
use App\Entity\Address;
use App\Entity\User;
use App\Repository\AddressRepository;
use App\Shipping\ShippingCostCalculator;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Gestion du carnet d'adresses d'un client. Supprimer une adresse n'affecte aucune commande (snapshots).
 */
final class AddressBook
{
    public const int MAX_ADDRESSES = 10;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly AddressRepository $addresses,
        private readonly ShippingCostCalculator $shipping,
    ) {
    }

    /**
     * @throws AddressBookFullException au-delà de la limite d'adresses
     */
    public function create(User $user, AddressData $data): Address
    {
        if ($this->addresses->countByUser($user) >= self::MAX_ADDRESSES) {
            throw new AddressBookFullException();
        }

        $address = new Address($user);
        $this->hydrate($address, $data);
        $user->addAddress($address);
        $this->entityManager->persist($address);
        $this->entityManager->flush();

        return $address;
    }

    public function update(Address $address, AddressData $data): void
    {
        $this->hydrate($address, $data);
        $this->entityManager->flush();
    }

    public function delete(Address $address): void
    {
        $address->getUser()->removeAddress($address);
        $this->entityManager->remove($address);
        $this->entityManager->flush();
    }

    /**
     * @param list<Address> $addresses
     *
     * @return list<string> identifiants (chaînes) des adresses dont le pays n'est pas livrable
     */
    public function undeliverableIds(array $addresses): array
    {
        $ids = [];
        foreach ($addresses as $address) {
            if (!$this->shipping->isDeliverable((string) $address->getCountryCode())) {
                $ids[] = $address->getId()->toRfc4122();
            }
        }

        return $ids;
    }

    private function hydrate(Address $address, AddressData $data): void
    {
        $address
            ->setLabel($this->nullIfBlank($data->label))
            ->setFirstName((string) $data->firstName)
            ->setLastName((string) $data->lastName)
            ->setCompany($this->nullIfBlank($data->company))
            ->setLine1((string) $data->line1)
            ->setLine2($this->nullIfBlank($data->line2))
            ->setPostalCode((string) $data->postalCode)
            ->setCity((string) $data->city)
            ->setCountryCode((string) $data->countryCode)
            ->setPhone($this->nullIfBlank($data->phone));
    }

    private function nullIfBlank(?string $value): ?string
    {
        $value = null === $value ? null : trim($value);

        return '' === $value ? null : $value;
    }
}
