<?php

declare(strict_types=1);

namespace App\Admin;

use App\Entity\Instrument;
use App\Entity\InstrumentFamily;
use App\Entity\Product;
use App\Entity\ShippingZone;
use App\Repository\InstrumentRepository;
use App\Repository\MenuItemRepository;
use App\Repository\MenuRepository;
use App\Repository\OrderItemRepository;

/**
 * Suppressions bloquées avec un message lisible (plutôt qu'une violation de clé étrangère, ADR 0005).
 */
final class DeletionGuard
{
    public function __construct(
        private readonly InstrumentRepository $instruments,
        private readonly MenuRepository $menus,
        private readonly MenuItemRepository $menuItems,
        private readonly OrderItemRepository $orderItems,
    ) {
    }

    /**
     * @return list<string> messages ; vide si la suppression est permise
     */
    public function blockersFor(object $entity): array
    {
        $blockers = [];

        if ($entity instanceof InstrumentFamily) {
            if (($n = $this->instruments->countByFamily($entity)) > 0) {
                $blockers[] = \sprintf('Cette famille contient %d instrument(s) : déplacez-les ou supprimez-les d\'abord.', $n);
            }
            if (($n = $this->menus->countByFamily($entity)) > 0) {
                $blockers[] = \sprintf('Cette famille est rattachée à %d menu(s) : détachez-les ou supprimez-les d\'abord.', $n);
            }
            if (($n = $this->menuItems->countByTargetFamily($entity)) > 0) {
                $blockers[] = \sprintf('Cette famille est la cible de %d entrée(s) de menu : modifiez-les ou supprimez-les d\'abord.', $n);
            }
        } elseif ($entity instanceof Instrument) {
            if (($n = $this->menuItems->countByTargetInstrument($entity)) > 0) {
                $blockers[] = \sprintf('Cet instrument est la cible de %d entrée(s) de menu : modifiez-les ou supprimez-les d\'abord.', $n);
            }
        } elseif ($entity instanceof Product) {
            if ($this->orderItems->countByProduct($entity) > 0) {
                $blockers[] = 'Ce produit figure dans des commandes : il ne peut pas être supprimé, dépubliez-le plutôt.';
            }
        } elseif ($entity instanceof ShippingZone) {
            $n = $entity->getCountries()->count();
            if ($n > 0) {
                $blockers[] = \sprintf('Cette zone compte %d pays : déplacez ou retirez d\'abord ses %d pays.', $n, $n);
            }
        }

        return $blockers;
    }
}
