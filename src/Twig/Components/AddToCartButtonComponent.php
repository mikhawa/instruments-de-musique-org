<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Cart\CartResult;
use App\Entity\Product;
use App\Repository\ProductRepository;
use App\Service\CartService;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\ComponentToolsTrait;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * Bouton « Ajouter au panier » : seul le slug est transmis par le client, le produit est relu en base.
 */
#[AsLiveComponent('AddToCartButton')]
final class AddToCartButtonComponent
{
    use ComponentToolsTrait;
    use DefaultActionTrait;

    #[LiveProp]
    public string $slug = '';

    #[LiveProp(writable: true)]
    public int $quantity = 1;

    #[LiveProp]
    public ?string $feedback = null;

    #[LiveProp]
    public bool $feedbackIsError = false;

    public function __construct(
        private readonly CartService $cart,
        private readonly ProductRepository $products,
    ) {
    }

    public function getProduct(): ?Product
    {
        return $this->products->findPublishedBySlugs([$this->slug])[0] ?? null;
    }

    public function isAvailable(): bool
    {
        return ($this->getProduct()?->getStock() ?? 0) > 0;
    }

    #[LiveAction]
    public function add(): void
    {
        $result = $this->cart->add($this->slug, max(1, $this->quantity));
        $this->quantity = 1;
        $this->feedbackIsError = false;

        switch ($result) {
            case CartResult::Done:
                $this->feedback = 'Ajouté au panier.';
                break;
            case CartResult::Capped:
                $this->feedback = 'Quantité plafonnée au stock disponible.';
                break;
            case CartResult::OutOfStock:
                $this->feedback = 'Ce produit est épuisé.';
                $this->feedbackIsError = true;
                break;
            default:
                $this->feedback = 'Ce produit n\'est pas disponible.';
                $this->feedbackIsError = true;
        }

        $this->emit('cart:updated');
    }
}
