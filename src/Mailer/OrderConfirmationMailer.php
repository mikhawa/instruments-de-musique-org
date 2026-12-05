<?php

declare(strict_types=1);

namespace App\Mailer;

use App\Entity\Order;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Intl\Countries;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\RouterInterface;

/**
 * Construit et met en file l'email de confirmation de paiement (ADR 0004 §5).
 * Le TemplatedEmail est sérialisé non rendu vers le transport async : son contexte ne contient
 * que des scalaires et des tableaux, lus dans les snapshots de la commande.
 */
final class OrderConfirmationMailer
{
    public function __construct(
        private readonly MailerInterface $mailer,
        private readonly RouterInterface $router,
        #[Autowire('%env(DEFAULT_URI)%')]
        private readonly string $defaultUri,
        #[Autowire(param: 'app.mailer.sender')]
        private readonly string $sender,
    ) {
    }

    /**
     * @throws \LogicException si le compte n'a plus d'email (anonymisé : ne peut pas payer)
     */
    public function send(Order $order): void
    {
        $email = $order->getUser()?->getEmail();
        if (null === $email) {
            throw new \LogicException('Impossible d\'envoyer la confirmation : le compte de la commande n\'a pas d\'email.');
        }

        $billing = $order->getBillingAddress();
        $message = (new TemplatedEmail())
            ->from(Address::create($this->sender))
            ->to(new Address($email, trim($billing->getFirstName().' '.$billing->getLastName())))
            ->subject(\sprintf('Confirmation de votre commande %s', $order->getReference()))
            ->locale('fr')
            ->htmlTemplate('emails/order_confirmation.html.twig')
            ->textTemplate('emails/order_confirmation.txt.twig')
            ->context($this->context($order));

        $this->mailer->send($message);
    }

    /**
     * Contexte du gabarit : UNIQUEMENT scalaires et tableaux (sérialisé vers messenger_messages).
     *
     * @return array<string, mixed>
     */
    public function context(Order $order): array
    {
        $items = [];
        foreach ($order->getItems() as $item) {
            $items[] = [
                'name' => $item->getProductName(),
                'quantity' => $item->getQuantity(),
                'unitPriceExclVatInCents' => $item->getUnitPriceExclVatInCents(),
                'lineTotalInclVatInCents' => $item->getLineTotalInclVatInCents(),
            ];
        }

        $shipping = $order->getShippingAddress();
        $shippingLines = array_values(array_filter([
            trim($shipping->getFirstName().' '.$shipping->getLastName()),
            $shipping->getCompany(),
            $shipping->getLine1(),
            $shipping->getLine2(),
            trim($shipping->getPostalCode().' '.$shipping->getCity()),
            Countries::exists($shipping->getCountryCode()) ? Countries::getName($shipping->getCountryCode(), 'fr') : $shipping->getCountryCode(),
        ], static fn (?string $line): bool => null !== $line && '' !== $line));

        return [
            'reference' => $order->getReference(),
            'paymentGateway' => $order->getPaymentGateway(),
            'firstName' => $order->getBillingAddress()->getFirstName(),
            'paidAt' => $order->getPaidAt()?->format(\DATE_ATOM),
            'items' => $items,
            'shippingInclVatInCents' => ($order->getShippingExclVatInCents() ?? 0) + ($order->getShippingVatInCents() ?? 0),
            'totalExclVatInCents' => $order->getTotalExclVatInCents(),
            'totalVatInCents' => $order->getTotalVatInCents(),
            'totalInclVatInCents' => $order->getTotalInclVatInCents(),
            'vatSummary' => $order->vatSummary(),
            'shippingAddress' => $shippingLines,
            'orderUrl' => $this->absoluteUrls()->generate('app_account_order_show', ['id' => $order->getId()->toRfc4122()], UrlGeneratorInterface::ABSOLUTE_URL),
        ];
    }

    /**
     * Générateur d'URL absolues fondé sur DEFAULT_URI, jamais sur la requête courante : l'en-tête Host
     * (falsifiable) ne peut pas se retrouver dans un lien envoyé par email.
     */
    private function absoluteUrls(): UrlGeneratorInterface
    {
        return new UrlGenerator($this->router->getRouteCollection(), RequestContext::fromUri($this->defaultUri));
    }
}
