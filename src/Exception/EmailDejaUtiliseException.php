<?php

declare(strict_types=1);

namespace App\Exception;

/**
 * Adresse e-mail déjà prise (doublon détecté par la contrainte d'unicité en base, cas de concurrence).
 */
final class EmailDejaUtiliseException extends \RuntimeException
{
}
