<?php

declare(strict_types=1);

namespace App\Payment\Fake;

use App\Entity\Order;
use App\Payment\PaymentGatewayInterface;
use App\Payment\PaymentResult;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Uid\Ulid;

/**
 * Passerelle factice (sandbox) : aucun débit réel. Passerelle active par défaut.
 */
#[AsAlias(PaymentGatewayInterface::class)]
final class FakePaymentGateway implements PaymentGatewayInterface
{
    public const string NAME = 'fake';

    public function __construct(
        private readonly UrlGeneratorInterface $urls,
        #[Autowire('%kernel.environment%')]
        private readonly string $environment,
        #[Autowire('%env(bool:APP_ALLOW_FAKE_PAYMENT)%')]
        private readonly bool $allowedInProd,
    ) {
    }

    /**
     * Garde-fou : en production, la passerelle factice exige APP_ALLOW_FAKE_PAYMENT=1.
     * Contrôlée à l'usage (et non à la compilation du conteneur) pour ne pas bloquer cache:clear / cache:warmup.
     */
    public function isAllowed(): bool
    {
        return 'prod' !== $this->environment || $this->allowedInProd;
    }

    /**
     * @throws ServiceUnavailableHttpException en production sans APP_ALLOW_FAKE_PAYMENT=1
     */
    public function assertAllowed(): void
    {
        if (!$this->isAllowed()) {
            throw new ServiceUnavailableHttpException(null, 'La passerelle de paiement factice est désactivée en production (APP_ALLOW_FAKE_PAYMENT=1 requis).');
        }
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
        $this->assertAllowed();

        return $this->urls->generate('app_fake_payment', ['id' => $order->getId()->toRfc4122()], UrlGeneratorInterface::ABSOLUTE_PATH);
    }

    /**
     * Convertit le scénario choisi en résultat de paiement, avec une référence neuve à chaque appel.
     */
    public function simulate(Order $order, FakePaymentScenario $scenario): PaymentResult
    {
        $this->assertAllowed();

        $reference = 'FAKE-'.new Ulid();
        $orderId = $order->getId();
        $amount = $order->getTotalInclVatInCents();

        return match ($scenario) {
            FakePaymentScenario::Success => PaymentResult::succeeded(self::NAME, $reference, $orderId, $amount, 'EUR'),
            FakePaymentScenario::Declined => PaymentResult::declined(self::NAME, $reference, $orderId, $amount, 'EUR', 'Fonds insuffisants'),
            FakePaymentScenario::Abandon => PaymentResult::abandoned(self::NAME, $reference, $orderId, $amount, 'EUR', 'Paiement abandonné'),
        };
    }
}
