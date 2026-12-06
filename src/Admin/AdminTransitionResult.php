<?php

declare(strict_types=1);

namespace App\Admin;

/**
 * Issue d'une transition demandée depuis l'administration (aucune exception pour un cas attendu).
 */
enum AdminTransitionResult
{
    case Applied;
    case NotAllowed;
}
