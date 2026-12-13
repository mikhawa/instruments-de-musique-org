<?php

declare(strict_types=1);

namespace App\Design;

/**
 * Thèmes du site public (ADR 0006). Liste blanche des valeurs acceptées dans le cookie `theme`.
 */
enum Theme: string
{
    public const COOKIE_NAME = 'theme';

    case Light = 'light';
    case Dark = 'dark';
}
