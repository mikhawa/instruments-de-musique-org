<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Entity\MenuItem;
use App\Repository\MenuRepository;
use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

/**
 * Affiche un menu par son slug : entrées publiées triées par position, entrées vers un contenu
 * non publié masquées ; menu inexistant ou non publié : rien n'est rendu.
 */
#[AsTwigComponent('Menu')]
final class Menu
{
    public string $slug = '';

    public function __construct(private readonly MenuRepository $menus)
    {
    }

    /**
     * @return list<MenuItem>
     */
    public function getItems(): array
    {
        $menu = $this->menus->findPublishedWithItems($this->slug);
        if (null === $menu) {
            return [];
        }

        return array_values(array_filter(
            $menu->getItems()->toArray(),
            static fn (MenuItem $item): bool => $item->isPublished() && match ($item->getTargetType()) {
                'family' => true === $item->getTargetFamily()?->isPublished(),
                'instrument' => true === $item->getTargetInstrument()?->isPublished()
                    && true === $item->getTargetInstrument()->getFamily()?->isPublished(),
                default => true,
            },
        ));
    }
}
