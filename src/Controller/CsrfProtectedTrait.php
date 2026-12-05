<?php

declare(strict_types=1);

namespace App\Controller;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Vérification du jeton CSRF dans le corps du contrôleur, pour obtenir une vraie 403.
 *
 * L'attribut #[IsCsrfTokenValid] lève une exception d'authentification (redirection vers la connexion) et
 * s'évalue avant #[IsGranted] : un tiers verrait une redirection au lieu d'une 404. Ici, #[IsGranted] (404) passe
 * d'abord, puis le jeton est contrôlé ; à utiliser dans les contrôleurs étendant AbstractController.
 */
trait CsrfProtectedTrait
{
    /**
     * @throws AccessDeniedHttpException jeton absent ou invalide (403)
     */
    private function denyUnlessCsrfValid(Request $request, string $tokenId, string $tokenKey = '_token'): void
    {
        if (!$this->isCsrfTokenValid($tokenId, (string) $request->request->get($tokenKey))) {
            throw new AccessDeniedHttpException('Jeton CSRF invalide.');
        }
    }
}
