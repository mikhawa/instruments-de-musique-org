<?php

declare(strict_types=1);

namespace App\Security;

enum AdminRoleChangeResult
{
    case Granted;
    case Revoked;
    case AlreadyAdmin;
    case NotAdmin;
    case SelfRevocation;
    case LastAdmin;
    case Anonymized;
}
