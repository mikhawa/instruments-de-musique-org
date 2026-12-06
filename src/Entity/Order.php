<?php

declare(strict_types=1);

namespace App\Entity;

use App\Entity\Embeddable\AddressSnapshot;
use App\Enum\OrderStatus;
use App\Pricing\Vat;
use App\Repository\OrderRepository;
use App\Shipping\Carrier;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Commande. Clé primaire : UUIDv7 généré à la construction. Table « orders » (« order » est réservé en SQL).
 * Montants en centimes (int). Le statut ne change que via le workflow « order_process ».
 */
#[ORM\Entity(repositoryClass: OrderRepository::class)]
#[ORM\Table(name: 'orders')]
#[ORM\Index(name: 'idx_orders_user_created', columns: ['user_id', 'created_at'])]
#[ORM\Index(name: 'idx_orders_status', columns: ['status'])]
#[ORM\Index(name: 'idx_orders_addresses_anonymized', columns: ['addresses_anonymized_at', 'created_at'])]
#[ORM\UniqueConstraint(name: 'uniq_orders_payment', columns: ['payment_gateway', 'payment_reference'])]
#[ORM\HasLifecycleCallbacks]
class Order
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    #[ORM\Column(length: 20, unique: true, nullable: true)]
    #[Assert\Regex(pattern: '/^CMD-\d{4}-\d{6,}$/')]
    private ?string $reference = null;

    #[ORM\Column(length: 32, enumType: OrderStatus::class)]
    private OrderStatus $status;

    /** Port HT ; null tant que le port n'est pas appliqué. */
    #[ORM\Column(nullable: true, options: ['unsigned' => true])]
    #[Assert\PositiveOrZero]
    private ?int $shippingExclVatInCents = null;

    #[ORM\Column(nullable: true, options: ['unsigned' => true])]
    #[Assert\PositiveOrZero]
    private ?int $shippingVatInCents = null;

    #[ORM\Column(options: ['unsigned' => true, 'default' => 0])]
    #[Assert\PositiveOrZero]
    private int $totalExclVatInCents = 0;

    #[ORM\Column(options: ['unsigned' => true, 'default' => 0])]
    #[Assert\PositiveOrZero]
    private int $totalVatInCents = 0;

    #[ORM\Column(options: ['unsigned' => true, 'default' => 0])]
    #[Assert\PositiveOrZero]
    private int $totalInclVatInCents = 0;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $addressesAnonymizedAt = null;

    /** Passerelle ayant encaissé le paiement (ex. « fake ») ; null tant que la commande n'est pas payée. */
    #[ORM\Column(length: 20, nullable: true)]
    private ?string $paymentGateway = null;

    /** Référence de transaction de la passerelle ; unique avec la passerelle. */
    #[ORM\Column(length: 64, nullable: true)]
    private ?string $paymentReference = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $paidAt = null;

    #[ORM\Column(length: 20, nullable: true, enumType: Carrier::class)]
    private ?Carrier $carrier = null;

    /** Numéro de suivi du colis ; effacé à l'anonymisation (RGPD). */
    #[ORM\Column(length: 64, nullable: true)]
    private ?string $trackingNumber = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $shippedAt = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column]
    private \DateTimeImmutable $updatedAt;

    /** @var Collection<int, OrderItem> */
    #[ORM\OneToMany(targetEntity: OrderItem::class, mappedBy: 'order', cascade: ['persist'])]
    #[Assert\Valid]
    #[Assert\Count(min: 1)]
    private Collection $items;

    /** @var Collection<int, OrderShippingVatShare> */
    #[ORM\OneToMany(targetEntity: OrderShippingVatShare::class, mappedBy: 'order', cascade: ['persist'])]
    private Collection $shippingVatShares;

    /**
     * Une commande naît au checkout, avec son client et ses deux adresses (copiées) : jamais sans adresses.
     */
    public function __construct(
        #[ORM\ManyToOne(targetEntity: User::class, inversedBy: 'orders')]
        #[ORM\JoinColumn(name: 'user_id', nullable: false, onDelete: 'RESTRICT')]
        #[Assert\NotNull]
        private readonly User $user,
        #[ORM\Embedded(class: AddressSnapshot::class, columnPrefix: 'shipping_')]
        #[Assert\Valid]
        private AddressSnapshot $shippingAddress,
        #[ORM\Embedded(class: AddressSnapshot::class, columnPrefix: 'billing_')]
        #[Assert\Valid]
        private AddressSnapshot $billingAddress,
    ) {
        $this->id = Uuid::v7();
        $this->status = OrderStatus::Cart;
        $this->createdAt = new \DateTimeImmutable();
        $this->updatedAt = new \DateTimeImmutable();
        $this->items = new ArrayCollection();
        $this->shippingVatShares = new ArrayCollection();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getUser(): ?User
    {
        return $this->user;
    }

    public function getReference(): ?string
    {
        return $this->reference;
    }

    /**
     * Attribue le numéro de commande, une seule fois (appelée par l'écouteur de numérotation).
     */
    public function assignReference(string $reference): void
    {
        if (null !== $this->reference) {
            throw new \LogicException('Le numéro de commande est déjà attribué.');
        }
        $this->reference = $reference;
    }

    public function getShippingAddress(): AddressSnapshot
    {
        return $this->shippingAddress;
    }

    public function getBillingAddress(): AddressSnapshot
    {
        return $this->billingAddress;
    }

    /**
     * Remplace les deux snapshots par une version anonymisée (pays conservé) ; idempotente.
     */
    public function anonymizeAddresses(\DateTimeImmutable $at): void
    {
        if (null !== $this->addressesAnonymizedAt) {
            return;
        }
        $this->shippingAddress = AddressSnapshot::anonymized($this->shippingAddress->getCountryCode());
        $this->billingAddress = AddressSnapshot::anonymized($this->billingAddress->getCountryCode());
        $this->addressesAnonymizedAt = $at;
        $this->trackingNumber = null;
    }

    public function getAddressesAnonymizedAt(): ?\DateTimeImmutable
    {
        return $this->addressesAnonymizedAt;
    }

    public function getStatus(): OrderStatus
    {
        return $this->status;
    }

    /**
     * Réservé au MethodMarkingStore du workflow « order_process » : ne jamais l'appeler directement,
     * les changements d'état passent par App\Order\OrderWorkflow.
     *
     * @internal
     *
     * @param array<string, mixed> $context
     */
    public function setStatus(OrderStatus $status, array $context = []): void
    {
        $this->status = $status;
    }

    /**
     * Enregistre les traces du paiement : réservée à `OrderPaymentRecorder` (`transition.pay`).
     * Ne change pas le statut (c'est le workflow qui le fait).
     */
    public function recordPayment(string $gateway, string $reference, \DateTimeImmutable $paidAt): void
    {
        if (OrderStatus::PendingPayment !== $this->status) {
            throw new \LogicException('Le paiement ne peut être enregistré que sur une commande « pending_payment ».');
        }
        if (null !== $this->paidAt) {
            throw new \LogicException('Le paiement de cette commande est déjà enregistré.');
        }
        if ('' === $gateway || \strlen($gateway) > 20) {
            throw new \InvalidArgumentException('La passerelle de paiement doit compter de 1 à 20 caractères.');
        }
        if ('' === $reference || \strlen($reference) > 64) {
            throw new \InvalidArgumentException('La référence de paiement doit compter de 1 à 64 caractères.');
        }
        $this->paymentGateway = $gateway;
        $this->paymentReference = $reference;
        $this->paidAt = $paidAt;
    }

    /**
     * Enregistre l'expédition : réservée à `OrderShipmentRecorder` (`transition.ship`).
     * Ne change pas le statut (c'est le workflow qui le fait).
     */
    public function recordShipment(Carrier $carrier, string $trackingNumber, \DateTimeImmutable $shippedAt): void
    {
        if (OrderStatus::Paid !== $this->status) {
            throw new \LogicException('L\'expédition ne peut être enregistrée que sur une commande « paid ».');
        }
        if (null !== $this->shippedAt) {
            throw new \LogicException('L\'expédition de cette commande est déjà enregistrée.');
        }
        if ('' === $trackingNumber || \strlen($trackingNumber) > 64) {
            throw new \InvalidArgumentException('Le numéro de suivi doit compter de 1 à 64 caractères.');
        }
        $this->carrier = $carrier;
        $this->trackingNumber = $trackingNumber;
        $this->shippedAt = $shippedAt;
    }

    public function getCarrier(): ?Carrier
    {
        return $this->carrier;
    }

    public function getTrackingNumber(): ?string
    {
        return $this->trackingNumber;
    }

    public function getShippedAt(): ?\DateTimeImmutable
    {
        return $this->shippedAt;
    }

    public function getPaymentGateway(): ?string
    {
        return $this->paymentGateway;
    }

    public function getPaymentReference(): ?string
    {
        return $this->paymentReference;
    }

    public function getPaidAt(): ?\DateTimeImmutable
    {
        return $this->paidAt;
    }

    public function getShippingExclVatInCents(): ?int
    {
        return $this->shippingExclVatInCents;
    }

    public function getShippingVatInCents(): ?int
    {
        return $this->shippingVatInCents;
    }

    public function getTotalExclVatInCents(): int
    {
        return $this->totalExclVatInCents;
    }

    public function getTotalVatInCents(): int
    {
        return $this->totalVatInCents;
    }

    public function getTotalInclVatInCents(): int
    {
        return $this->totalInclVatInCents;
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
     * @return Collection<int, OrderItem>
     */
    public function getItems(): Collection
    {
        return $this->items;
    }

    /**
     * @return Collection<int, OrderShippingVatShare>
     */
    public function getShippingVatShares(): Collection
    {
        return $this->shippingVatShares;
    }

    /**
     * Récapitulatif de la TVA par taux (points de base), calculé par sommes des montants figés (lignes et port) :
     * aucun recalcul de TVA.
     *
     * @return array<int, array{base: int, vat: int}>
     */
    public function vatSummary(): array
    {
        $summary = [];
        foreach ($this->items as $item) {
            $rate = $item->getVatRateBasisPoints();
            $summary[$rate] ??= ['base' => 0, 'vat' => 0];
            $summary[$rate]['base'] += $item->getLineTotalExclVatInCents();
            $summary[$rate]['vat'] += $item->getLineVatInCents();
        }
        foreach ($this->shippingVatShares as $share) {
            $rate = $share->getVatRateBasisPoints();
            $summary[$rate] ??= ['base' => 0, 'vat' => 0];
            $summary[$rate]['base'] += $share->getShippingExclVatInCents();
            $summary[$rate]['vat'] += $share->getVatInCents();
        }
        ksort($summary);

        return $summary;
    }

    /**
     * Ajoute une ligne (uniquement tant que la commande est un panier, et avant le port) et recalcule les totaux.
     */
    public function addItem(OrderItem $item): static
    {
        $this->assertCart();
        if (null !== $this->shippingExclVatInCents) {
            throw new \LogicException('Les lignes doivent être ajoutées avant l\'application du port.');
        }

        if (!$this->items->contains($item)) {
            $this->items->add($item);
        }
        $this->recalculateTotals();

        return $this;
    }

    /**
     * Applique le port HT (une seule fois, après les lignes) : ventile la TVA du port par taux
     * au prorata du HT des lignes, crée les parts et recalcule les totaux.
     */
    public function applyShipping(int $shippingExclVatInCents): void
    {
        $this->assertCart();
        if (null !== $this->shippingExclVatInCents) {
            throw new \LogicException('Le port a déjà été appliqué.');
        }
        if ($shippingExclVatInCents < 0) {
            throw new \InvalidArgumentException('Le port ne peut pas être négatif.');
        }
        if ($this->items->isEmpty()) {
            throw new \LogicException('Le port s\'applique après l\'ajout des lignes.');
        }

        $baseByRate = [];
        foreach ($this->items as $item) {
            $rate = $item->getVatRateBasisPoints();
            $baseByRate[$rate] = ($baseByRate[$rate] ?? 0) + $item->getLineTotalExclVatInCents();
        }

        $shippingVat = 0;
        foreach (Vat::splitShipping($shippingExclVatInCents, $baseByRate) as $rate => $part) {
            $vat = Vat::amount($part, $rate);
            $this->shippingVatShares->add(new OrderShippingVatShare($this, $rate, $part, $vat));
            $shippingVat += $vat;
        }

        $this->shippingExclVatInCents = $shippingExclVatInCents;
        $this->shippingVatInCents = $shippingVat;
        $this->recalculateTotals();
    }

    /**
     * Prête pour le passage à « pending_payment » : au moins une ligne et port appliqué
     * (utilisée par la garde de la transition, étape 9).
     */
    public function isReadyForCheckout(): bool
    {
        return !$this->items->isEmpty() && null !== $this->shippingExclVatInCents;
    }

    private function assertCart(): void
    {
        if (OrderStatus::Cart !== $this->status) {
            throw new \LogicException('Les montants ne peuvent être modifiés que sur une commande au statut « cart ».');
        }
    }

    /**
     * Totaux = sommes des lignes et du port (jamais recalculés sur le total).
     */
    private function recalculateTotals(): void
    {
        $exclVat = $this->shippingExclVatInCents ?? 0;
        $vat = $this->shippingVatInCents ?? 0;
        foreach ($this->items as $item) {
            $exclVat += $item->getLineTotalExclVatInCents();
            $vat += $item->getLineVatInCents();
        }
        $this->totalExclVatInCents = $exclVat;
        $this->totalVatInCents = $vat;
        $this->totalInclVatInCents = $exclVat + $vat;
    }
}
