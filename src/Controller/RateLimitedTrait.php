<?php

declare(strict_types=1);

namespace App\Controller;

use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * Consomme un jeton du limiteur de l'utilisateur ; à appeler APRÈS le voter et le contrôle CSRF,
 * pour qu'un tiers garde sa 404 et qu'une requête invalide ne consomme rien.
 */
trait RateLimitedTrait
{
    /**
     * @throws TooManyRequestsHttpException quota dépassé (429, en-tête Retry-After)
     */
    private function denyUnlessWithinRateLimit(RateLimiterFactoryInterface $factory, string $key): void
    {
        $limit = $factory->create($key)->consume();
        if (!$limit->isAccepted()) {
            $retryAfter = max(1, $limit->getRetryAfter()->getTimestamp() - time());

            throw new TooManyRequestsHttpException($retryAfter, 'Trop de tentatives : réessayez plus tard.');
        }
    }
}
