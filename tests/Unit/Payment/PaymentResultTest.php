<?php

declare(strict_types=1);

namespace App\Tests\Unit\Payment;

use App\Payment\PaymentResult;
use App\Payment\PaymentStatus;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class PaymentResultTest extends TestCase
{
    public function testLesFabriquesPositionnentLeBonStatut(): void
    {
        $id = Uuid::v7();

        self::assertSame(PaymentStatus::Succeeded, PaymentResult::succeeded('fake', 'FAKE-1', $id)->status);
        self::assertSame(PaymentStatus::Declined, PaymentResult::declined('fake', 'FAKE-1', $id, 'Fonds insuffisants')->status);
        self::assertSame(PaymentStatus::Abandoned, PaymentResult::abandoned('fake', 'FAKE-1', $id)->status);
    }

    public function testLeResultatPorteLaCommandeLaPasserelleEtLeMessage(): void
    {
        $id = Uuid::v7();

        $resultat = PaymentResult::declined('fake', 'FAKE-9', $id, 'Fonds insuffisants');

        self::assertSame('fake', $resultat->gateway);
        self::assertTrue($id->equals($resultat->orderId), 'Même commande.');
        self::assertSame('FAKE-9', $resultat->transactionReference);
        self::assertSame('Fonds insuffisants', $resultat->message);
    }

    public function testUneReferenceDeTransactionVideEstRefusee(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        PaymentResult::succeeded('fake', '   ', Uuid::v7());
    }
}
