<?php

declare(strict_types=1);

namespace App\Payment\Fake;

/**
 * Scénarios proposés par la passerelle factice (valeur = champ « scenario » du formulaire).
 */
enum FakePaymentScenario: string
{
    case Success = 'succes';
    case Declined = 'echec';
    case Abandon = 'abandon';

    public function label(): string
    {
        return match ($this) {
            self::Success => 'Simuler un succès',
            self::Declined => 'Simuler un échec (fonds insuffisants)',
            self::Abandon => 'Simuler un abandon',
        };
    }
}
