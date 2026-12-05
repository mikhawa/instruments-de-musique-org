<?php

declare(strict_types=1);

namespace App\Tests\Unit\Payment;

use App\Payment\Fake\FakePaymentGateway;
use App\Payment\Fake\FakePaymentScenario;
use App\Payment\PaymentStatus;
use App\Tests\Support\Construction;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class FakePaymentGatewayTest extends TestCase
{
    private function passerelle(): FakePaymentGateway
    {
        return new FakePaymentGateway($this->createStub(UrlGeneratorInterface::class), 'test', false);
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

    public function testSimulateRenseigneLeTtcDeLaCommandeEtLaDeviseEur(): void
    {
        $order = Construction::order();
        $passerelle = $this->passerelle();

        foreach (FakePaymentScenario::cases() as $scenario) {
            $resultat = $passerelle->simulate($order, $scenario);

            self::assertSame($order->getTotalInclVatInCents(), $resultat->amountInCents, 'Le montant est le TTC de la commande ('.$scenario->value.').');
            self::assertSame('EUR', $resultat->currency);
        }
    }

    /**
     * @return iterable<string, array{string, bool, bool}>
     */
    public static function autorisations(): iterable
    {
        yield 'prod sans autorisation' => ['prod', false, false];
        yield 'prod avec APP_ALLOW_FAKE_PAYMENT' => ['prod', true, true];
        yield 'dev sans autorisation' => ['dev', false, true];
        yield 'test sans autorisation' => ['test', false, true];
        yield 'dev avec autorisation' => ['dev', true, true];
    }

    #[DataProvider('autorisations')]
    public function testIsAllowedSelonLEnvironnementEtLAutorisation(string $environnement, bool $autoriseEnProd, bool $attendu): void
    {
        $passerelle = new FakePaymentGateway($this->createStub(UrlGeneratorInterface::class), $environnement, $autoriseEnProd);

        self::assertSame($attendu, $passerelle->isAllowed());
    }

    private function passerelleEnProdNonAutorisee(): FakePaymentGateway
    {
        return new FakePaymentGateway($this->createStub(UrlGeneratorInterface::class), 'prod', false);
    }

    public function testAssertAllowedLeveUne503EnProdNonAutorisee(): void
    {
        try {
            $this->passerelleEnProdNonAutorisee()->assertAllowed();
            self::fail('Une 503 est attendue en production sans APP_ALLOW_FAKE_PAYMENT.');
        } catch (ServiceUnavailableHttpException $e) {
            self::assertSame(503, $e->getStatusCode());
            self::assertStringContainsString('APP_ALLOW_FAKE_PAYMENT', $e->getMessage());
        }
    }

    public function testAssertAllowedNeLeveRienQuandLaPasserelleEstAutorisee(): void
    {
        $this->passerelle()->assertAllowed();
        (new FakePaymentGateway($this->createStub(UrlGeneratorInterface::class), 'prod', true))->assertAllowed();

        $this->expectNotToPerformAssertions();
    }

    public function testStartLeveUne503EnProdNonAutorisee(): void
    {
        $this->expectException(ServiceUnavailableHttpException::class);

        $this->passerelleEnProdNonAutorisee()->start(Construction::order());
    }

    public function testSimulateLeveUne503EnProdNonAutoriseePourChaqueScenario(): void
    {
        $order = Construction::order();
        $passerelle = $this->passerelleEnProdNonAutorisee();

        foreach (FakePaymentScenario::cases() as $scenario) {
            try {
                $passerelle->simulate($order, $scenario);
                self::fail('simulate() doit refuser le scénario '.$scenario->value.' en production non autorisée.');
            } catch (ServiceUnavailableHttpException $e) {
                self::assertSame(503, $e->getStatusCode());
            }
        }
    }

    public function testStartRenvoieUnCheminAbsoluSansHoteVersLaPasserelle(): void
    {
        $order = Construction::order();
        $urls = $this->createMock(UrlGeneratorInterface::class);
        $urls->expects(self::once())
            ->method('generate')
            ->with('app_fake_payment', ['id' => $order->getId()->toRfc4122()], UrlGeneratorInterface::ABSOLUTE_PATH)
            ->willReturn('/commande/'.$order->getId()->toRfc4122().'/paiement-factice');

        $chemin = (new FakePaymentGateway($urls, 'test', false))->start($order);

        self::assertStringStartsWith('/commande/', $chemin);
    }
}
