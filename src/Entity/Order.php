<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\OrderStatus;
use App\Repository\OrderRepository;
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
#[ORM\HasLifecycleCallbacks]
class Order
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: User::class, inversedBy: 'orders')]
    #[ORM\JoinColumn(name: 'user_id', nullable: false, onDelete: 'RESTRICT')]
    #[Assert\NotNull]
    private ?User $user = null;

    #[ORM\Column(length: 32, enumType: OrderStatus::class)]
    private OrderStatus $status;

    #[ORM\Column(options: ['unsigned' => true, 'default' => 0])]
    #[Assert\PositiveOrZero]
    private int $totalInCents = 0;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column]
    private \DateTimeImmutable $updatedAt;

    /** @var Collection<int, OrderItem> */
    #[ORM\OneToMany(targetEntity: OrderItem::class, mappedBy: 'order', cascade: ['persist'])]
    #[Assert\Valid]
    #[Assert\Count(min: 1)]
    private Collection $items;

    public function __construct()
    {
        $this->id = Uuid::v7();
        $this->status = OrderStatus::Cart;
        $this->createdAt = new \DateTimeImmutable();
        $this->updatedAt = new \DateTimeImmutable();
        $this->items = new ArrayCollection();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getUser(): ?User
    {
        return $this->user;
    }

    public function setUser(User $user): static
    {
        $this->user = $user;

        return $this;
    }

    public function getStatus(): OrderStatus
    {
        return $this->status;
    }

    /**
     * Réservé au MethodMarkingStore du workflow « order_process » : ne jamais l'appeler directement,
     * les changements d'état passent par WorkflowInterface::apply().
     *
     * @internal
     *
     * @param array<string, mixed> $context
     */
    public function setStatus(OrderStatus $status, array $context = []): void
    {
        $this->status = $status;
    }

    public function getTotalInCents(): int
    {
        return $this->totalInCents;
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
     * Ajoute une ligne (uniquement tant que la commande est un panier) et recalcule le total.
     */
    public function addItem(OrderItem $item): static
    {
        if (OrderStatus::Cart !== $this->status) {
            throw new \LogicException('Les lignes ne peuvent être ajoutées qu\'à une commande au statut « cart ».');
        }

        if (!$this->items->contains($item)) {
            $this->items->add($item);
        }
        $this->recalculateTotal();

        return $this;
    }

    private function recalculateTotal(): void
    {
        $total = 0;
        foreach ($this->items as $item) {
            $total += $item->getLineTotalInCents();
        }
        $this->totalInCents = $total;
    }
}
