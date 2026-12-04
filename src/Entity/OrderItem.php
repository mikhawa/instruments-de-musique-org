<?php

declare(strict_types=1);

namespace App\Entity;

use App\Pricing\Vat;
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

    #[ORM\Column(options: ['unsigned' => true])]
    private readonly int $lineTotalExclVatInCents;

    #[ORM\Column(options: ['unsigned' => true])]
    private readonly int $lineVatInCents;

    #[ORM\Column(options: ['unsigned' => true])]
    private readonly int $lineTotalInclVatInCents;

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
        private readonly int $unitPriceExclVatInCents,
        #[ORM\Column(type: 'smallint', options: ['unsigned' => true])]
        #[Assert\Range(min: 0, max: 10000)]
        private readonly int $vatRateBasisPoints,
        #[ORM\Column(options: ['unsigned' => true])]
        #[Assert\Positive]
        private readonly int $quantity,
    ) {
        // Montants de ligne figés à la construction (arrondi par ligne, cf. App\Pricing\Vat).
        $this->lineTotalExclVatInCents = $unitPriceExclVatInCents * $quantity;
        $this->lineVatInCents = Vat::amount($this->lineTotalExclVatInCents, $vatRateBasisPoints);
        $this->lineTotalInclVatInCents = $this->lineTotalExclVatInCents + $this->lineVatInCents;
    }

    /**
     * Crée la ligne en copiant nom, image, prix HT et taux de TVA du produit, puis l'ajoute à la commande.
     */
    public static function fromProduct(Order $order, Product $product, int $quantity): self
    {
        $item = new self(
            $order,
            $product,
            (string) $product->getName(),
            $product->getImageFilename(),
            (int) $product->getPriceExclVatInCents(),
            $product->getVatRateBasisPoints(),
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

    public function getUnitPriceExclVatInCents(): int
    {
        return $this->unitPriceExclVatInCents;
    }

    public function getVatRateBasisPoints(): int
    {
        return $this->vatRateBasisPoints;
    }

    public function getQuantity(): int
    {
        return $this->quantity;
    }

    public function getLineTotalExclVatInCents(): int
    {
        return $this->lineTotalExclVatInCents;
    }

    public function getLineVatInCents(): int
    {
        return $this->lineVatInCents;
    }

    public function getLineTotalInclVatInCents(): int
    {
        return $this->lineTotalInclVatInCents;
    }
}
