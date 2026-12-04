<?php

declare(strict_types=1);

namespace App\Service;

use App\Cart\CartLine;
use App\Cart\CartResult;
use App\Cart\CartTotals;
use App\Entity\Product;
use App\Repository\ProductRepository;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Panier en session : uniquement `[productSlug => quantity]`. Les produits sont rechargés en base
 * à chaque lecture ; les lignes obsolètes sont ajustées et signalées par getAdjustments().
 */
final class CartService
{
    private const SESSION_KEY = 'cart';
    private const SLUG_PATTERN = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/';

    /** @var list<string> */
    private array $adjustments = [];

    public function __construct(
        private readonly RequestStack $requestStack,
        private readonly ProductRepository $products,
    ) {
    }

    /**
     * Ajoute une quantité (plafonnée au stock, quantité totale de la ligne comprise).
     */
    public function add(string $slug, int $qty = 1): CartResult
    {
        if ($qty < 1) {
            return CartResult::Ignored;
        }
        $product = $this->findProduct($slug);
        if (null === $product) {
            return CartResult::Ignored;
        }

        // Quantité demandée bornée à stock + 1 avant l'addition : évite un débordement d'entier
        // (quantité client énorme → float → TypeError) tout en signalant encore le plafonnement.
        return $this->apply($product, ($this->read()[$slug] ?? 0) + min($qty, $product->getStock() + 1));
    }

    /**
     * Fixe la quantité d'une ligne déjà présente ; 0 ou moins retire la ligne.
     */
    public function setQuantity(string $slug, int $qty): CartResult
    {
        $cart = $this->read();
        if (!isset($cart[$slug])) {
            return CartResult::Ignored;
        }
        if ($qty <= 0) {
            $this->remove($slug);

            return CartResult::Removed;
        }
        $product = $this->findProduct($slug);
        if (null === $product) {
            $this->remove($slug);

            return CartResult::Ignored;
        }

        return $this->apply($product, $qty);
    }

    public function remove(string $slug): void
    {
        $cart = $this->read();
        unset($cart[$slug]);
        $this->write($cart);
    }

    public function clear(): void
    {
        $this->requestStack->getSession()->remove(self::SESSION_KEY);
    }

    /**
     * Nombre total d'articles (somme des quantités en session, sans accès à la base).
     */
    public function count(): int
    {
        return array_sum($this->read());
    }

    /**
     * Lignes du panier, dans l'ordre d'ajout. Les lignes obsolètes (produit disparu, non publié,
     * épuisé) sont retirées de la session, les quantités excessives ramenées au stock.
     *
     * @return list<CartLine>
     */
    public function getLines(): array
    {
        $cart = $this->read();
        if ([] === $cart) {
            return [];
        }

        $found = [];
        foreach ($this->products->findPublishedBySlugs(array_map(strval(...), array_keys($cart))) as $product) {
            $found[(string) $product->getSlug()] = $product;
        }

        $lines = [];
        $clean = [];
        foreach ($cart as $slug => $quantity) {
            $slug = (string) $slug; // une clé numérique est convertie en int par PHP
            $product = $found[$slug] ?? null;
            if (null === $product) {
                $this->adjustments[] = \sprintf('Un article n\'est plus disponible et a été retiré de votre panier (%s).', $slug);
                continue;
            }
            if ($product->getStock() < 1) {
                $this->adjustments[] = \sprintf('« %s » est épuisé et a été retiré de votre panier.', $product->getName());
                continue;
            }
            if ($quantity > $product->getStock()) {
                $quantity = $product->getStock();
                $this->adjustments[] = \sprintf('La quantité de « %s » a été ramenée au stock disponible (%d).', $product->getName(), $quantity);
            }
            $clean[$slug] = $quantity;
            $lines[] = new CartLine($product, $quantity);
        }

        if ($clean !== $cart) {
            $this->write($clean);
        }

        return $lines;
    }

    /**
     * Totaux = sommes des lignes. Si $lines est omis, les lignes sont rechargées.
     *
     * @param list<CartLine>|null $lines
     */
    public function getTotals(?array $lines = null): CartTotals
    {
        $lines ??= $this->getLines();
        $excl = $vat = $incl = $items = 0;
        foreach ($lines as $line) {
            $excl += $line->lineTotalExclVatInCents;
            $vat += $line->lineVatInCents;
            $incl += $line->lineTotalInclVatInCents;
            $items += $line->quantity;
        }

        return new CartTotals($excl, $vat, $incl, $items);
    }

    /**
     * Messages d'ajustement produits par getLines() pendant cette requête.
     *
     * @return list<string>
     */
    public function getAdjustments(): array
    {
        return array_values(array_unique($this->adjustments));
    }

    private function apply(Product $product, int $wanted): CartResult
    {
        $stock = $product->getStock();
        if ($stock < 1) {
            $this->remove((string) $product->getSlug());

            return CartResult::OutOfStock;
        }
        $quantity = min($wanted, $stock);
        $cart = $this->read();
        $cart[(string) $product->getSlug()] = $quantity;
        $this->write($cart);

        return $quantity < $wanted ? CartResult::Capped : CartResult::Done;
    }

    private function findProduct(string $slug): ?Product
    {
        if (\strlen($slug) > 150 || 1 !== preg_match(self::SLUG_PATTERN, $slug)) {
            return null;
        }

        return $this->products->findPublishedBySlugs([$slug])[0] ?? null;
    }

    /**
     * @return array<string, int>
     */
    private function read(): array
    {
        $raw = $this->requestStack->getSession()->get(self::SESSION_KEY, []);
        if (!\is_array($raw)) {
            return [];
        }
        $cart = [];
        foreach ($raw as $slug => $quantity) {
            if (\is_int($quantity) && $quantity > 0) {
                $cart[(string) $slug] = $quantity;
            }
        }

        return $cart;
    }

    /**
     * @param array<string, int> $cart
     */
    private function write(array $cart): void
    {
        $session = $this->requestStack->getSession();
        if ([] === $cart) {
            $session->remove(self::SESSION_KEY);
        } else {
            $session->set(self::SESSION_KEY, $cart);
        }
    }
}
