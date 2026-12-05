<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Enum\OrderStatus;
use App\Factory\ProductFactory;
use App\Payment\Fake\FakePaymentGateway;
use App\Payment\Fake\FakePaymentScenario;
use App\Payment\PaymentOutcome;
use App\Payment\PaymentResultHandler;
use App\Tests\Support\IntegrationTestCase;
use App\Tests\Support\LitLesEmailsEnFile;
use PHPUnit\Framework\Attributes\Group;

/**
 * Concurrence réelle sur le dernier exemplaire : deux processus PHP, deux connexions, un seul verrou FOR UPDATE sur product.
 */
final class PaiementConcurrenceTest extends IntegrationTestCase
{
    use LitLesEmailsEnFile;

    #[Group('concurrence')]
    public function testLeSecondPaiementAttendLeVerrouPuConstateLaRuptureEtAnnule(): void
    {
        $produit = ProductFactory::createOne(['stock' => 2]);
        $premiere = $this->passerCommande(null, OrderStatus::PendingPayment, $produit, 2);
        $seconde = $this->passerCommande(null, OrderStatus::PendingPayment, $produit, 2);
        $handler = self::getContainer()->get(PaymentResultHandler::class);
        $passerelle = self::getContainer()->get(FakePaymentGateway::class);

        // Le parent paie la première commande dans une transaction qu'il garde ouverte : le verrou sur product est tenu.
        $connexion = $this->connection();
        $connexion->beginTransaction();
        $traitement = $handler->handle($passerelle->simulate($premiere, FakePaymentScenario::Success));
        self::assertSame(PaymentOutcome::Paid, $traitement->outcome, 'Le parent paie la première commande.');

        $racine = \dirname(__DIR__, 2);
        $processus = proc_open(
            [\PHP_BINARY, $racine.'/tests/Support/paiement_concurrent.php', $seconde->getId()->toRfc4122()],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            $racine,
            array_merge(getenv(), ['APP_ENV' => 'test', 'APP_DEBUG' => '1']),
        );
        self::assertIsResource($processus, 'Le processus concurrent doit démarrer.');
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);

        try {
            // Tant que le parent tient le verrou, l'enfant ne doit ni terminer ni afficher quoi que ce soit.
            $finDeLAttente = microtime(true) + 3.0;
            while (microtime(true) < $finDeLAttente) {
                usleep(100_000);
                if (!proc_get_status($processus)['running']) {
                    self::fail('Le second paiement doit attendre le verrou : sortie prématurée. stdout : '.stream_get_contents($pipes[1]).' stderr : '.stream_get_contents($pipes[2]));
                }
            }
            self::assertSame('', (string) stream_get_contents($pipes[1]), 'Aucune sortie tant que le verrou est tenu.');

            $connexion->commit();

            $sortie = '';
            $delai = microtime(true) + 30.0;
            while (microtime(true) < $delai && proc_get_status($processus)['running']) {
                $sortie .= (string) stream_get_contents($pipes[1]);
                usleep(100_000);
            }
            $sortie .= (string) stream_get_contents($pipes[1]);
            $erreurs = (string) stream_get_contents($pipes[2]);
        } finally {
            if ($connexion->isTransactionActive()) {
                $connexion->rollBack();
            }
            proc_terminate($processus);
            proc_close($processus);
        }

        self::assertSame(PaymentOutcome::OutOfStock->name, trim($sortie), 'L\'enfant constate la rupture après le commit du parent. stderr : '.$erreurs);
        self::assertSame(0, (int) $connexion->fetchOne('SELECT stock FROM product WHERE slug = :s', ['s' => $produit->getSlug()]), 'Stock à zéro, jamais négatif.');
        self::assertSame('paid', $connexion->fetchOne('SELECT status FROM orders WHERE id = :id', ['id' => $premiere->getId()->toBinary()]));
        $ligne = $connexion->fetchAssociative('SELECT status, paid_at, payment_reference FROM orders WHERE id = :id', ['id' => $seconde->getId()->toBinary()]);
        self::assertIsArray($ligne);
        self::assertSame('cancelled', $ligne['status'], 'La seconde commande est annulée d\'office.');
        self::assertNull($ligne['paid_at']);
        self::assertNull($ligne['payment_reference']);
        self::assertSame(1, $this->nombreDEmailsEnFile(), 'Un seul email : celui de la commande payée.');
    }
}
