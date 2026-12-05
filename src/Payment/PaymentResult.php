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
        public ?string $message = null,
    ) {
        if ('' === trim($transactionReference)) {
            throw new \InvalidArgumentException('La référence de transaction ne peut pas être vide.');
        }
    }

    public static function succeeded(string $gateway, string $transactionReference, Uuid $orderId, ?string $message = null): self
    {
        return new self($gateway, $orderId, PaymentStatus::Succeeded, $transactionReference, $message);
    }

    public static function declined(string $gateway, string $transactionReference, Uuid $orderId, ?string $message = null): self
    {
        return new self($gateway, $orderId, PaymentStatus::Declined, $transactionReference, $message);
    }

    public static function abandoned(string $gateway, string $transactionReference, Uuid $orderId, ?string $message = null): self
    {
        return new self($gateway, $orderId, PaymentStatus::Abandoned, $transactionReference, $message);
    }
}
