<?php

declare(strict_types=1);

namespace App\Twig;

use App\Design\Theme;
use Symfony\Component\HttpFoundation\RequestStack;
use Twig\Attribute\AsTwigFunction;

/**
 * Thème choisi par le visiteur (cookie `theme`), lu au rendu serveur pour éviter tout flash.
 */
final class ThemeExtension
{
    public function __construct(private readonly RequestStack $requestStack)
    {
    }

    /**
     * @return string|null `light`, `dark`, ou null (cookie absent ou invalide : le thème du système s'applique)
     */
    #[AsTwigFunction('theme')]
    public function theme(): ?string
    {
        $valeur = $this->requestStack->getCurrentRequest()?->cookies->all()[Theme::COOKIE_NAME] ?? null;

        return \is_string($valeur) ? Theme::tryFrom($valeur)?->value : null;
    }
}
