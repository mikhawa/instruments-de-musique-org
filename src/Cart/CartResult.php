<?php

declare(strict_types=1);

namespace App\Cart;

/**
 * Résultat d'une modification du panier.
 */
enum CartResult: string
{
    /** Quantité demandée appliquée telle quelle. */
    case Done = 'done';
    /** Quantité plafonnée au stock disponible. */
    case Capped = 'capped';
    /** Ligne retirée (quantité nulle ou négative demandée). */
    case Removed = 'removed';
    /** Produit épuisé : rien n'est ajouté. */
    case OutOfStock = 'out_of_stock';
    /** Slug mal formé, produit inconnu, non publié ou absent du panier : ignoré. */
    case Ignored = 'ignored';
}
