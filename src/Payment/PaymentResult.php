<?php

declare(strict_types=1);

namespace App\Payment;

use Symfony\Component\Uid\Uuid;

/**
 * Résultat neutre d'un paiement, remis à PaymentResultHandler quelle que soit la passerelle.
 */
final readonly class PaymentResult
{
    /** Clé du contexte de la transition « pay » qui porte le paiement réussi. */
    public const string CONTEXT_KEY = 'payment';

    public function __construct(
        public string $gateway,
        public Uuid $orderId,
        public PaymentStatus $status,
        public string $transactionReference,
        public int $amountInCents,
        public string $currency,
        public ?string $message = null,
    ) {
        if ('' === trim($transactionReference)) {
            throw new \InvalidArgumentException('La référence de transaction ne peut pas être vide.');
        }
        if ($amountInCents < 0) {
            throw new \InvalidArgumentException('Le montant du paiement ne peut pas être négatif.');
        }
        if (1 !== preg_match('/^[A-Z]{3}\z/', $currency)) {
            throw new \InvalidArgumentException('La devise doit être un code de 3 lettres majuscules.');
        }
    }

    public static function succeeded(string $gateway, string $transactionReference, Uuid $orderId, int $amountInCents, string $currency, ?string $message = null): self
    {
        return new self($gateway, $orderId, PaymentStatus::Succeeded, $transactionReference, $amountInCents, $currency, $message);
    }

    public static function declined(string $gateway, string $transactionReference, Uuid $orderId, int $amountInCents, string $currency, ?string $message = null): self
    {
        return new self($gateway, $orderId, PaymentStatus::Declined, $transactionReference, $amountInCents, $currency, $message);
    }

    public static function abandoned(string $gateway, string $transactionReference, Uuid $orderId, int $amountInCents, string $currency, ?string $message = null): self
    {
        return new self($gateway, $orderId, PaymentStatus::Abandoned, $transactionReference, $amountInCents, $currency, $message);
    }
}
