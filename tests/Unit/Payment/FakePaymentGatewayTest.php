<?php

declare(strict_types=1);

namespace App\Tests\Unit\Payment;

use App\Payment\Fake\FakePaymentGateway;
use App\Payment\Fake\FakePaymentScenario;
use App\Payment\PaymentStatus;
use App\Tests\Support\Construction;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class FakePaymentGatewayTest extends TestCase
{
    private function passerelle(): FakePaymentGateway
    {
        return new FakePaymentGateway($this->createStub(UrlGeneratorInterface::class));
    }

    public function testLeNomStockeEnBaseEstFake(): void
    {
        self::assertSame('fake', $this->passerelle()->getName());
    }

    public function testChaqueScenarioDonneLeStatutAttendu(): void
    {
        $order = Construction::order();
        $passerelle = $this->passerelle();

        self::assertSame(PaymentStatus::Succeeded, $passerelle->simulate($order, FakePaymentScenario::Success)->status);
        self::assertSame(PaymentStatus::Declined, $passerelle->simulate($order, FakePaymentScenario::Declined)->status);
        self::assertSame(PaymentStatus::Abandoned, $passerelle->simulate($order, FakePaymentScenario::Abandon)->status);
    }

    public function testLeResultatVisseLaBonneCommandeAvecLaPasserelleFake(): void
    {
        $order = Construction::order();

        $resultat = $this->passerelle()->simulate($order, FakePaymentScenario::Success);

        self::assertSame('fake', $resultat->gateway);
        self::assertTrue($order->getId()->equals($resultat->orderId), 'Le résultat vise la commande simulée.');
    }

    public function testLaReferenceDeTransactionEstNeuveACHaqueAppelEtTientEnBase(): void
    {
        $order = Construction::order();
        $passerelle = $this->passerelle();

        $premiere = $passerelle->simulate($order, FakePaymentScenario::Success)->transactionReference;
        $seconde = $passerelle->simulate($order, FakePaymentScenario::Success)->transactionReference;

        self::assertNotSame($premiere, $seconde, 'Une référence neuve à chaque simulation (double clic = autre référence).');
        self::assertStringStartsWith('FAKE-', $premiere);
        self::assertLessThanOrEqual(64, \strlen($premiere), 'Doit tenir dans VARCHAR(64).');
    }

    public function testLEchecPorteUnMessageDeFondsInsuffisants(): void
    {
        $resultat = $this->passerelle()->simulate(Construction::order(), FakePaymentScenario::Declined);

        self::assertSame('Fonds insuffisants', $resultat->message);
    }

    public function testLesValeursDesScenariosCorrespondentAuFormulaire(): void
    {
        self::assertSame(FakePaymentScenario::Success, FakePaymentScenario::from('succes'));
        self::assertSame(FakePaymentScenario::Declined, FakePaymentScenario::from('echec'));
        self::assertSame(FakePaymentScenario::Abandon, FakePaymentScenario::from('abandon'));
    }
}
