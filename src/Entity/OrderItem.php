<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\OrderItemRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Ligne de commande : archive immuable (snapshot du nom, de l'image et du prix au moment de l'achat).
 */
#[ORM\Entity(repositoryClass: OrderItemRepository::class, readOnly: true)]
#[ORM\Table(name: 'order_item')]
class OrderItem
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private readonly int $id;

    public function __construct(
        #[ORM\ManyToOne(targetEntity: Order::class, inversedBy: 'items')]
        #[ORM\JoinColumn(name: 'order_id', nullable: false, onDelete: 'CASCADE')]
        private readonly Order $order,
        /** Lien de traçabilité uniquement (stock) : l'affichage lit les champs snapshot. */
        #[ORM\ManyToOne(targetEntity: Product::class)]
        #[ORM\JoinColumn(name: 'product_slug', referencedColumnName: 'slug', nullable: true, onDelete: 'SET NULL')]
        private readonly ?Product $product,
        #[ORM\Column(length: 255)]
        #[Assert\NotBlank]
        private readonly string $productName,
        #[ORM\Column(length: 255, nullable: true)]
        private readonly ?string $productImage,
        #[ORM\Column(options: ['unsigned' => true])]
        #[Assert\PositiveOrZero]
        private readonly int $unitPriceInCents,
        #[ORM\Column(options: ['unsigned' => true])]
        #[Assert\Positive]
        private readonly int $quantity,
    ) {
    }

    /**
     * Crée la ligne en copiant nom, image et prix du produit, puis l'ajoute à la commande.
     */
    public static function fromProduct(Order $order, Product $product, int $quantity): self
    {
        $item = new self(
            $order,
            $product,
            (string) $product->getName(),
            $product->getImageFilename(),
            (int) $product->getPriceInCents(),
            $quantity,
        );
        $order->addItem($item);

        return $item;
    }

    public function getId(): ?int
    {
        return $this->id ?? null;
    }

    public function getOrder(): Order
    {
        return $this->order;
    }

    public function getProduct(): ?Product
    {
        return $this->product;
    }

    public function getProductName(): string
    {
        return $this->productName;
    }

    public function getProductImage(): ?string
    {
        return $this->productImage;
    }

    public function getUnitPriceInCents(): int
    {
        return $this->unitPriceInCents;
    }

    public function getQuantity(): int
    {
        return $this->quantity;
    }

    public function getLineTotalInCents(): int
    {
        return $this->unitPriceInCents * $this->quantity;
    }
}
