<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\OrderShippingVatShareRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Part des frais de port affectée à un taux de TVA : archive immuable, une ligne par taux et par commande.
 */
#[ORM\Entity(repositoryClass: OrderShippingVatShareRepository::class, readOnly: true)]
#[ORM\Table(name: 'order_shipping_vat_share')]
#[ORM\UniqueConstraint(name: 'uniq_shipping_share_order_rate', columns: ['order_id', 'vat_rate_basis_points'])]
class OrderShippingVatShare
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private readonly int $id;

    public function __construct(
        #[ORM\ManyToOne(targetEntity: Order::class, inversedBy: 'shippingVatShares')]
        #[ORM\JoinColumn(name: 'order_id', nullable: false, onDelete: 'CASCADE')]
        private readonly Order $order,
        #[ORM\Column(type: 'smallint', options: ['unsigned' => true])]
        #[Assert\Range(min: 0, max: 10000)]
        private readonly int $vatRateBasisPoints,
        #[ORM\Column(options: ['unsigned' => true])]
        #[Assert\PositiveOrZero]
        private readonly int $shippingExclVatInCents,
        #[ORM\Column(options: ['unsigned' => true])]
        #[Assert\PositiveOrZero]
        private readonly int $vatInCents,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id ?? null;
    }

    public function getOrder(): Order
    {
        return $this->order;
    }

    public function getVatRateBasisPoints(): int
    {
        return $this->vatRateBasisPoints;
    }

    public function getShippingExclVatInCents(): int
    {
        return $this->shippingExclVatInCents;
    }

    public function getVatInCents(): int
    {
        return $this->vatInCents;
    }
}
