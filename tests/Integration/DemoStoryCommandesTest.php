<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Story\DemoStory;
use App\Tests\Support\IntegrationTestCase;
use App\Tests\Support\LitLesEmailsEnFile;

/**
 * Commandes de démo (partagées avec `doctrine:fixtures:load -n`) : statuts, traces de paiement, stocks et emails cohérents.
 */
final class DemoStoryCommandesTest extends IntegrationTestCase
{
    use LitLesEmailsEnFile;

    protected function setUp(): void
    {
        parent::setUp();
        DemoStory::load();
    }

    /**
     * @return array<string, array<string, mixed>> lignes d'orders indexées par statut (un seul exemplaire de chaque dans la démo)
     */
    private function commandesParStatut(): array
    {
        $lignes = $this->connection()->fetchAllAssociative('SELECT status, reference, payment_gateway, payment_reference, paid_at, total_excl_vat_in_cents, total_vat_in_cents, total_incl_vat_in_cents FROM orders ORDER BY reference');
        $parStatut = [];
        foreach ($lignes as $ligne) {
            $parStatut[(string) $ligne['status']] = $ligne;
        }

        return $parStatut;
    }

    private function stock(string $slug): int
    {
        return (int) $this->connection()->fetchOne('SELECT stock FROM product WHERE slug = :s', ['s' => $slug]);
    }

    public function testLaDemoContientQuatreCommandesDeQuatreStatutsDistincts(): void
    {
        $parStatut = $this->commandesParStatut();

        self::assertCount(4, $parStatut, 'Une commande par statut : pending_payment, cancelled, paid, shipped.');
        self::assertEqualsCanonicalizing(['pending_payment', 'cancelled', 'paid', 'shipped'], array_keys($parStatut));
    }

    public function testSeulesLesCommandesPayeeEtExpedieePortentUnPaiementDeLaPasserelleFactice(): void
    {
        foreach ($this->commandesParStatut() as $statut => $ligne) {
            if (\in_array($statut, ['paid', 'shipped'], true)) {
                self::assertSame('fake', $ligne['payment_gateway'], sprintf('Commande %s : passerelle factice.', $statut));
                self::assertStringStartsWith('FAKE-', (string) $ligne['payment_reference']);
                self::assertNotNull($ligne['paid_at']);
                continue;
            }
            self::assertNull($ligne['payment_gateway'], sprintf('Commande %s : aucune trace de paiement.', $statut));
            self::assertNull($ligne['payment_reference']);
            self::assertNull($ligne['paid_at']);
        }
    }

    public function testLesReferencesDePaiementSontDistinctes(): void
    {
        $parStatut = $this->commandesParStatut();

        self::assertNotSame($parStatut['paid']['payment_reference'], $parStatut['shipped']['payment_reference']);
    }

    public function testLeStockNEstDecrementeQueParLesCommandesPayeeEtExpediee(): void
    {
        self::assertSame(24, $this->stock('cajon-flamenco'), '25 - 1.');
        self::assertSame(38, $this->stock('partition-suites-violoncelle-bach'), '40 - 2.');
        self::assertSame(8, $this->stock('trompette-si-bemol-etude'), '9 - 1.');
        self::assertSame(8, $this->stock('guitare-classique-cedre'), 'Commande en attente : stock intact.');
        self::assertSame(12, $this->stock('flute-traversiere-argentee'), 'Commande annulée : stock intact.');
    }

    public function testDeuxEmailsDeConfirmationSontEnFilePourLesDeuxCommandesPayees(): void
    {
        $emails = $this->emailsEnFile();

        self::assertCount(2, $emails, 'Payée et expédiée ont toutes deux été payées par le chemin réel.');
        self::assertSame(2, $this->nombreDEmailsEnFile());
        foreach ($emails as $email) {
            self::assertSame('client@example.test', $email->getTo()[0]->getAddress());
        }
    }

    public function testLesTotauxDesCommandesDeDemoSontCoherentsEnCentimes(): void
    {
        foreach ($this->commandesParStatut() as $statut => $ligne) {
            self::assertSame(
                (int) $ligne['total_excl_vat_in_cents'] + (int) $ligne['total_vat_in_cents'],
                (int) $ligne['total_incl_vat_in_cents'],
                sprintf('Commande %s : HT + TVA = TTC.', $statut),
            );
        }
    }
}
