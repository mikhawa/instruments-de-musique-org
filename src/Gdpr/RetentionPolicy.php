<?php

declare(strict_types=1);

namespace App\Gdpr;

/**
 * Dates limites de conservation des adresses de commandes (RGPD). Classe pure : l'heure est passée en paramètre.
 */
final class RetentionPolicy
{
    private const string FUSEAU_METIER = 'Europe/Brussels';

    /**
     * Commandes payées : conservées jusqu'au 1er janvier (heure de Bruxelles) de l'année courante moins $years.
     *
     * @throws \InvalidArgumentException si $years < 1
     */
    public static function paidOrdersCutoff(\DateTimeImmutable $now, int $years): \DateTimeImmutable
    {
        if ($years < 1) {
            throw new \InvalidArgumentException('Le délai de conservation des commandes payées doit être d\'au moins 1 an.');
        }

        $annee = (int) $now->setTimezone(new \DateTimeZone(self::FUSEAU_METIER))->format('Y') - $years;
        $limite = new \DateTimeImmutable(sprintf('%d-01-01 00:00:00', $annee), new \DateTimeZone(self::FUSEAU_METIER));

        return self::versFuseauColonnes($limite);
    }

    /**
     * Commandes jamais payées : conservées $months mois à compter de leur création.
     *
     * @throws \InvalidArgumentException si $months < 1
     */
    public static function unpaidOrdersCutoff(\DateTimeImmutable $now, int $months): \DateTimeImmutable
    {
        if ($months < 1) {
            throw new \InvalidArgumentException('Le délai de conservation des commandes non payées doit être d\'au moins 1 mois.');
        }

        $limite = $now->setTimezone(new \DateTimeZone(self::FUSEAU_METIER))->sub(new \DateInterval(sprintf('P%dM', $months)));

        return self::versFuseauColonnes($limite);
    }

    /** Les colonnes created_at sont écrites dans le fuseau par défaut de PHP. */
    private static function versFuseauColonnes(\DateTimeImmutable $date): \DateTimeImmutable
    {
        return $date->setTimezone(new \DateTimeZone(date_default_timezone_get()));
    }
}
