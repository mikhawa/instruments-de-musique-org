<?php

declare(strict_types=1);

/**
 * Processus enfant du test de concurrence au paiement : traite un paiement réussi (passerelle factice) pour la commande
 * dont l'identifiant est passé en argument, sur sa propre connexion, et affiche l'issue (nom de PaymentOutcome).
 * Bloque tant qu'une autre transaction tient le verrou des lignes product concernées.
 */

use App\Entity\Order;
use App\Kernel;
use App\Payment\Fake\FakePaymentGateway;
use App\Payment\Fake\FakePaymentScenario;
use App\Payment\PaymentResultHandler;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Container\ContainerInterface;
use Symfony\Component\Uid\Uuid;

require \dirname(__DIR__).'/bootstrap.php';

$kernel = new Kernel('test', true);
$kernel->boot();

$service = static function (ContainerInterface $conteneur, string $id): object {
    $trouve = $conteneur->get($id);
    \assert(\is_object($trouve));

    return $trouve;
};
$conteneurDeTest = $service($kernel->getContainer(), 'test.service_container');
\assert($conteneurDeTest instanceof ContainerInterface);
$em = $service($conteneurDeTest, EntityManagerInterface::class);
\assert($em instanceof EntityManagerInterface);
$handler = $service($conteneurDeTest, PaymentResultHandler::class);
\assert($handler instanceof PaymentResultHandler);
$passerelle = $service($conteneurDeTest, FakePaymentGateway::class);
\assert($passerelle instanceof FakePaymentGateway);

$order = $em->find(Order::class, Uuid::fromString((string) ($argv[1] ?? '')));
\assert($order instanceof Order);

echo $handler->handle($passerelle->simulate($order, FakePaymentScenario::Success))->outcome->name;
