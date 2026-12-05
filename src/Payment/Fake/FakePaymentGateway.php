<?php

declare(strict_types=1);

namespace App\Payment\Fake;

use App\Entity\Order;
use App\Payment\PaymentGatewayInterface;
use App\Payment\PaymentResult;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Uid\Ulid;

/**
 * Passerelle factice (sandbox) : aucun débit réel. Passerelle active par défaut.
 */
#[AsAlias(PaymentGatewayInterface::class)]
final class FakePaymentGateway implements PaymentGatewayInterface
{
    public const string NAME = 'fake';

    public function __construct(private readonly UrlGeneratorInterface $urls)
    {
    }

    public function getName(): string
    {
        return self::NAME;
    }

    /**
     * L'URL est générée à l'appel (la route « app_fake_payment » est créée avec FakePaymentController).
     */
    public function start(Order $order): string
    {
        return $this->urls->generate('app_fake_payment', ['id' => $order->getId()->toRfc4122()], UrlGeneratorInterface::ABSOLUTE_URL);
    }

    /**
     * Convertit le scénario choisi en résultat de paiement, avec une référence neuve à chaque appel.
     */
    public function simulate(Order $order, FakePaymentScenario $scenario): PaymentResult
    {
        $reference = 'FAKE-'.new Ulid();
        $orderId = $order->getId();

        return match ($scenario) {
            FakePaymentScenario::Success => PaymentResult::succeeded(self::NAME, $reference, $orderId),
            FakePaymentScenario::Declined => PaymentResult::declined(self::NAME, $reference, $orderId, 'Fonds insuffisants'),
            FakePaymentScenario::Abandon => PaymentResult::abandoned(self::NAME, $reference, $orderId, 'Paiement abandonné'),
        };
    }
}
