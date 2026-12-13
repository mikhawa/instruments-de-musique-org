<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Entity\MenuItem;
use App\Repository\MenuRepository;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

/**
 * Affiche un menu par son slug : entrées publiées triées par position, entrées vers un contenu
 * non publié masquées ; menu inexistant ou non publié : rien n'est rendu.
 */
#[AsTwigComponent('Menu')]
final class Menu
{
    public string $slug = '';

    public function __construct(
        private readonly MenuRepository $menus,
        private readonly RequestStack $requestStack,
    ) {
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

    /**
     * Entrée correspondant à la page courante (sans requête supplémentaire) : route et slug pour une
     * famille ou un instrument, chemin exact pour une URL libre.
     */
    public function isCurrent(MenuItem $item): bool
    {
        $request = $this->requestStack->getMainRequest();
        if (null === $request) {
            return false;
        }

        $route = $request->attributes->get('_route');
        $slug = $request->attributes->get('slug');

        return match ($item->getTargetType()) {
            'family' => 'app_family_show' === $route && $slug === $item->getTargetFamily()?->getSlug(),
            'instrument' => 'app_instrument_show' === $route && $slug === $item->getTargetInstrument()?->getSlug(),
            default => null !== $item->getUrl() && $item->getUrl() === $request->getPathInfo(),
        };
    }
}
