<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\OrderSequenceRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Compteur de numérotation des commandes (une ligne par année).
 * Mappée uniquement pour que les migrations connaissent la table : elle n'est lue et écrite
 * qu'en SQL, sous verrou, par OrderReferenceGenerator.
 */
#[ORM\Entity(repositoryClass: OrderSequenceRepository::class)]
#[ORM\Table(name: 'order_sequence')]
class OrderSequence
{
    #[ORM\Id]
    #[ORM\Column(name: 'year', type: 'smallint', options: ['unsigned' => true])]
    private int $year;

    #[ORM\Column(options: ['unsigned' => true, 'default' => 0])]
    private int $lastNumber = 0;

    public function __construct(int $year)
    {
        $this->year = $year;
    }

    public function getYear(): int
    {
        return $this->year;
    }

    public function getLastNumber(): int
    {
        return $this->lastNumber;
    }
}
