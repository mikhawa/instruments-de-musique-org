<?php

declare(strict_types=1);

/**
 * Processus enfant du test de concurrence au checkout : applique la transition « checkout » sur la commande dont
 * l'identifiant est passé en argument (connexion propre) et affiche la référence attribuée. Bloque tant qu'une autre
 * transaction tient le verrou de la table order_sequence.
 */

use App\Entity\Order;
use App\Kernel;
use App\Order\OrderTransition;
use App\Order\OrderWorkflow;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Container\ContainerInterface;
use Symfony\Component\Uid\Uuid;

require \dirname(__DIR__).'/bootstrap.php';

// Mode debug comme les tests : même conteneur compilé, services privés exposés par « test.service_container ».
$kernel = new Kernel('test', true);
$kernel->boot();

// Accès par identifiant dynamique : les services privés ne sont lisibles que par « test.service_container ».
$service = static function (ContainerInterface $conteneur, string $id): object {
    $trouve = $conteneur->get($id);
    \assert(\is_object($trouve));

    return $trouve;
};
$conteneurDeTest = $service($kernel->getContainer(), 'test.service_container');
\assert($conteneurDeTest instanceof ContainerInterface);
$em = $service($conteneurDeTest, EntityManagerInterface::class);
\assert($em instanceof EntityManagerInterface);
$workflow = $service($conteneurDeTest, OrderWorkflow::class);
\assert($workflow instanceof OrderWorkflow);

$order = $em->find(Order::class, Uuid::fromString((string) ($argv[1] ?? '')));
\assert($order instanceof Order);

$workflow->transition($order, OrderTransition::Checkout);

echo $order->getReference();
