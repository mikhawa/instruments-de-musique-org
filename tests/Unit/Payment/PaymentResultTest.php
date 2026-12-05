<?php

declare(strict_types=1);

namespace App\Tests\Unit\Payment;

use App\Payment\PaymentResult;
use App\Payment\PaymentStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class PaymentResultTest extends TestCase
{
    public function testLesFabriquesPositionnentLeBonStatut(): void
    {
        $id = Uuid::v7();

        self::assertSame(PaymentStatus::Succeeded, PaymentResult::succeeded('fake', 'FAKE-1', $id, 100, 'EUR')->status);
        self::assertSame(PaymentStatus::Declined, PaymentResult::declined('fake', 'FAKE-1', $id, 100, 'EUR', 'Fonds insuffisants')->status);
        self::assertSame(PaymentStatus::Abandoned, PaymentResult::abandoned('fake', 'FAKE-1', $id, 100, 'EUR')->status);
    }

    public function testLeResultatPorteLaCommandeLaPasserelleEtLeMessage(): void
    {
        $id = Uuid::v7();

        $resultat = PaymentResult::declined('fake', 'FAKE-9', $id, 100, 'EUR', 'Fonds insuffisants');

        self::assertSame('fake', $resultat->gateway);
        self::assertTrue($id->equals($resultat->orderId), 'Même commande.');
        self::assertSame('FAKE-9', $resultat->transactionReference);
        self::assertSame('Fonds insuffisants', $resultat->message);
    }

    public function testUneReferenceDeTransactionVideEstRefusee(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        PaymentResult::succeeded('fake', '   ', Uuid::v7(), 100, 'EUR');
    }

    public function testUnMontantNegatifEstRefuse(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        PaymentResult::succeeded('fake', 'FAKE-1', Uuid::v7(), -1, 'EUR');
    }

    public function testUnMontantNulEtLaDeviseEurSontAcceptes(): void
    {
        $resultat = PaymentResult::succeeded('fake', 'FAKE-1', Uuid::v7(), 0, 'EUR');

        self::assertSame(0, $resultat->amountInCents, 'Montant nul accepté.');
        self::assertSame('EUR', $resultat->currency);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function devisesInvalides(): iterable
    {
        yield 'minuscules' => ['eur'];
        yield 'deux lettres' => ['EU'];
        yield 'quatre lettres' => ['EURO'];
        yield 'vide' => [''];
        yield 'chiffres' => ['E1R'];
        yield 'retour à la ligne final' => ["EUR\n"];
    }

    #[DataProvider('devisesInvalides')]
    public function testUneDeviseHorsFormatIso4217EstRefusee(string $devise): void
    {
        $this->expectException(\InvalidArgumentException::class);

        PaymentResult::succeeded('fake', 'FAKE-1', Uuid::v7(), 100, $devise);
    }
}
