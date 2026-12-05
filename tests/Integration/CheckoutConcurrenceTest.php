<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Order\OrderTransition;
use App\Order\OrderWorkflow;
use App\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * Concurrence réelle sur la numérotation au checkout : deux processus PHP, deux connexions, un seul verrou order_sequence.
 */
final class CheckoutConcurrenceTest extends IntegrationTestCase
{
    #[Group('concurrence')]
    public function testUnSecondCheckoutAttendLeVerrouPuObtientLeNumeroSuivant(): void
    {
        $premiere = $this->persistOrder();
        $seconde = $this->persistOrder();
        $workflow = self::getContainer()->get(OrderWorkflow::class);
        $annee = (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Brussels')))->format('Y');

        // Le parent prend le verrou de order_sequence dans une transaction qu'il garde ouverte.
        $connexion = $this->connection();
        $connexion->beginTransaction();
        $workflow->apply($premiere, OrderTransition::Checkout);
        $this->em()->flush();

        $racine = \dirname(__DIR__, 2);
        $processus = proc_open(
            [\PHP_BINARY, $racine.'/tests/Support/checkout_concurrent.php', $seconde->getId()->toRfc4122()],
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
                    self::fail('Le second checkout doit attendre le verrou : sortie prématurée. stdout : '.stream_get_contents($pipes[1]).' stderr : '.stream_get_contents($pipes[2]));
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

        $referenceParent = sprintf('CMD-%s-000001', $annee);
        $referenceEnfant = sprintf('CMD-%s-000002', $annee);
        self::assertSame($referenceParent, $premiere->getReference(), 'Le parent obtient le numéro 1.');
        self::assertSame($referenceEnfant, trim($sortie), 'L\'enfant obtient le numéro 2 après le commit. stderr : '.$erreurs);
        self::assertNotSame($premiere->getReference(), trim($sortie), 'Les deux références sont distinctes.');
    }
}
