<?php

declare(strict_types=1);

namespace App\Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * ADR 0004 : le paiement d'une commande n'a qu'un chemin (PaymentResultHandler -> workflow -> OrderPaymentRecorder -> StockKeeper).
 */
final class PaiementUniquePointDEntreeTest extends TestCase
{
    /**
     * @return list<string> chemins relatifs à src/ des fichiers contenant le motif
     */
    private function fichiersContenant(string $motif): array
    {
        $trouves = [];
        foreach ((new Finder())->files()->in(\dirname(__DIR__, 3).'/src')->name('*.php') as $fichier) {
            if (str_contains($fichier->getContents(), $motif)) {
                $trouves[] = $fichier->getRelativePathname();
            }
        }
        sort($trouves);

        return $trouves;
    }

    public function testRecordPaymentNEstAppeleQueParLEcouteurDeLaTransition(): void
    {
        self::assertSame(['EventSubscriber/OrderPaymentRecorder.php'], $this->fichiersContenant('->recordPayment('), 'Seul OrderPaymentRecorder (transition.pay) enregistre un paiement.');
    }

    public function testLaTransitionPayNEstUtiliseeQueParLeGestionnaireDeResultat(): void
    {
        self::assertSame(['Payment/PaymentResultHandler.php'], $this->fichiersContenant('OrderTransition::Pay'), 'DemoStory passe par le handler ; aucun autre code ne paie une commande.');
    }

    public function testLeStockNEstDecrementeQueParStockKeeper(): void
    {
        self::assertSame(['Inventory/StockKeeper.php'], $this->fichiersContenant('->decrementStock('), 'Seul StockKeeper décrémente le stock.');
    }

    public function testAucunEnvoiDeMailSynchroneHorsDesMailersDeCommande(): void
    {
        self::assertSame(['Mailer/OrderConfirmationMailer.php', 'Mailer/OrderShippedMailer.php'], $this->fichiersContenant('->send($message)'), 'Seuls OrderConfirmationMailer et OrderShippedMailer envoient un email.');
    }
}
