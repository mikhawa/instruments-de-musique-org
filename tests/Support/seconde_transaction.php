<?php

declare(strict_types=1);

/**
 * Processus enfant du test de concurrence : ouvre sa propre connexion (kernel de test), demande un numéro
 * de commande dans une transaction et l'affiche. Bloque tant qu'une autre transaction tient le verrou.
 */

use App\Kernel;
use App\Order\OrderReferenceGenerator;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\MockClock;

require \dirname(__DIR__).'/bootstrap.php';

$kernel = new Kernel('test', false);
$kernel->boot();
$em = $kernel->getContainer()->get('doctrine')->getManager();
\assert($em instanceof EntityManagerInterface);

$generateur = new OrderReferenceGenerator($em, new MockClock('2026-06-15 12:00:00', 'Europe/Brussels'));
$reference = $em->wrapInTransaction(static fn (): string => $generateur->next());

echo $reference;
