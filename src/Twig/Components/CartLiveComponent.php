<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Cart\CartLine;
use App\Cart\CartResult;
use App\Cart\CartTotals;
use App\Service\CartService;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveArg;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\ComponentToolsTrait;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * Page panier : lignes, totaux, modification des quantités, retrait et vidage. Aucune LiveProp :
 * l'état vit en session (CartService), le client n'envoie que des slugs et des quantités entières.
 */
#[AsLiveComponent('CartLive')]
final class CartLiveComponent
{
    use ComponentToolsTrait;
    use DefaultActionTrait;

    /** Message d'information de la dernière action (non modifiable côté client). */
    #[LiveProp]
    public ?string $notice = null;

    /** @var list<CartLine>|null */
    private ?array $lines = null;

    public function __construct(private readonly CartService $cart)
    {
    }

    /**
     * @return list<CartLine>
     */
    public function getLines(): array
    {
        return $this->lines ??= $this->cart->getLines();
    }

    public function getTotals(): CartTotals
    {
        return $this->cart->getTotals($this->getLines());
    }

    /**
     * @return list<string>
     */
    public function getAdjustments(): array
    {
        $this->getLines();

        return $this->cart->getAdjustments();
    }

    #[LiveAction]
    public function setQuantity(#[LiveArg] string $slug, #[LiveArg] int $quantity): void
    {
        $result = $this->cart->setQuantity($slug, $quantity);
        $this->notice = CartResult::Capped === $result ? 'Quantité plafonnée au stock disponible.' : null;
        $this->changed();
    }

    #[LiveAction]
    public function remove(#[LiveArg] string $slug): void
    {
        $this->cart->remove($slug);
        $this->notice = null;
        $this->changed();
    }

    #[LiveAction]
    public function clear(): void
    {
        $this->cart->clear();
        $this->notice = null;
        $this->changed();
    }

    private function changed(): void
    {
        $this->lines = null;
        $this->emit('cart:updated');
    }
}
