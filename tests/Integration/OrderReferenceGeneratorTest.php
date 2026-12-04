<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Order\OrderReferenceGenerator;
use App\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Clock\MockClock;

final class OrderReferenceGeneratorTest extends IntegrationTestCase
{
    private function generateur(string $maintenant = '2026-06-15 12:00:00'): OrderReferenceGenerator
    {
        return new OrderReferenceGenerator($this->em(), new MockClock($maintenant, 'Europe/Brussels'));
    }

    public function testAppelsSuccessifsDonnentUneSuiteContinue(): void
    {
        $generateur = $this->generateur();

        $references = $this->em()->wrapInTransaction(static fn (): array => [$generateur->next(), $generateur->next()]);

        self::assertSame(['CMD-2026-000001', 'CMD-2026-000002'], $references);
    }

    public function testLaSuiteContinueEntreDeuxTransactions(): void
    {
        $generateur = $this->generateur();

        $premiere = $this->em()->wrapInTransaction(static fn (): string => $generateur->next());
        $seconde = $this->em()->wrapInTransaction(static fn (): string => $generateur->next());

        self::assertSame('CMD-2026-000001', $premiere);
        self::assertSame('CMD-2026-000002', $seconde);
    }

    public function testChangementDAnneeRepartA1(): void
    {
        $em = $this->em();
        $en2026 = $this->generateur('2026-12-30 10:00:00');
        $en2027 = $this->generateur('2027-01-02 10:00:00');

        $refs = [
            $em->wrapInTransaction(static fn (): string => $en2026->next()),
            $em->wrapInTransaction(static fn (): string => $en2026->next()),
            $em->wrapInTransaction(static fn (): string => $en2027->next()),
            $em->wrapInTransaction(static fn (): string => $en2026->next()),
        ];

        self::assertSame(['CMD-2026-000001', 'CMD-2026-000002', 'CMD-2027-000001', 'CMD-2026-000003'], $refs, 'Chaque année a son compteur.');
    }

    public function testAnneeCalculeeDansLeFuseauDeBruxelles(): void
    {
        // 31/12/2026 23:30 UTC = 01/01/2027 00:30 à Bruxelles.
        $generateur = $this->generateur('2026-12-31 23:30:00');
        $reference = $this->em()->wrapInTransaction(static fn (): string => $generateur->next(new \DateTimeImmutable('2026-12-31 23:30:00', new \DateTimeZone('UTC'))));

        self::assertSame('CMD-2027-000001', $reference, 'L\'année est celle du fuseau Europe/Brussels.');
    }

    public function testDateExpliciteUtiliseeAvantLHorloge(): void
    {
        $generateur = $this->generateur('2026-06-15 12:00:00');
        $reference = $this->em()->wrapInTransaction(static fn (): string => $generateur->next(new \DateTimeImmutable('2030-03-01 10:00:00', new \DateTimeZone('Europe/Brussels'))));

        self::assertSame('CMD-2030-000001', $reference);
    }

    public function testTransactionAnnuleeNeLaisseAucunTrou(): void
    {
        $generateur = $this->generateur();
        $connexion = $this->connection();

        $connexion->beginTransaction();
        self::assertSame('CMD-2026-000001', $generateur->next(), 'Premier numéro (transaction qui sera annulée).');
        $connexion->rollBack();

        $reference = $this->em()->wrapInTransaction(static fn (): string => $generateur->next());

        self::assertSame('CMD-2026-000001', $reference, 'Le numéro annulé doit être réutilisé : pas de trou.');
    }

    public function testExceptionDansLaTransactionAnnuleLIncrement(): void
    {
        $generateur = $this->generateur();
        $connexion = $this->connection();
        $this->em()->wrapInTransaction(static fn (): string => $generateur->next());

        // Transaction gérée à la main : wrapInTransaction() fermerait l'EntityManager sur exception.
        $connexion->beginTransaction();
        try {
            $generateur->next();
            throw new \RuntimeException('Échec simulé après attribution du numéro.');
        } catch (\RuntimeException) {
            $connexion->rollBack();
        }

        $reference = $this->em()->wrapInTransaction(static fn (): string => $generateur->next());
        self::assertSame('CMD-2026-000002', $reference, 'Le numéro 2 n\'a pas été consommé par la transaction échouée.');
    }

    public function testAppelHorsTransactionLeveUneLogicException(): void
    {
        $this->expectException(\LogicException::class);
        $this->generateur()->next();
    }

    /**
     * Concurrence réelle : une seconde connexion (processus PHP distinct) doit attendre le verrou de ligne
     * de la première transaction, puis obtenir le numéro suivant, sans doublon.
     */
    #[Group('concurrence')]
    public function testSecondeTransactionAttendLeVerrouPuObtientLeNumeroSuivant(): void
    {
        $generateur = $this->generateur('2026-06-15 12:00:00');
        $connexion = $this->connection();
        $connexion->beginTransaction();
        $premiere = $generateur->next();

        $racine = \dirname(__DIR__, 2);
        $processus = proc_open(
            [\PHP_BINARY, $racine.'/tests/Support/seconde_transaction.php'],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            $racine,
            array_merge(getenv(), ['APP_ENV' => 'test', 'APP_DEBUG' => '0']),
        );
        self::assertIsResource($processus, 'Le processus concurrent doit démarrer.');
        // Pipes non bloquants : lire un pipe bloquant figerait le test tant que l'enfant tourne (donc sans jamais committer).
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);

        try {
            // Tant que la première transaction tient le verrou, le processus doit rester bloqué.
            $finDeLAttente = microtime(true) + 3.0;
            while (microtime(true) < $finDeLAttente) {
                usleep(100_000);
                if (!proc_get_status($processus)['running']) {
                    self::fail('La seconde transaction doit attendre le verrou : sortie prématurée. stdout : '.stream_get_contents($pipes[1]).' stderr : '.stream_get_contents($pipes[2]));
                }
            }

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

        self::assertSame('CMD-2026-000001', $premiere, 'La première transaction obtient le numéro 1.');
        self::assertSame('CMD-2026-000002', trim($sortie), 'La seconde transaction doit obtenir le numéro 2 après le commit. stderr : '.$erreurs);
    }
}
