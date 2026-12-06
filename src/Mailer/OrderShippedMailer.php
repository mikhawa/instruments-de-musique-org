<?php

declare(strict_types=1);

namespace App\Mailer;

use App\Entity\Order;
use Psr\Log\LoggerInterface;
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
 * Construit et met en file l'email d'expédition (ADR 0005 §14), sur le modèle d'OrderConfirmationMailer :
 * contexte du gabarit limité aux scalaires et tableaux (sérialisé vers le transport async).
 */
final class OrderShippedMailer
{
    public function __construct(
        private readonly MailerInterface $mailer,
        private readonly RouterInterface $router,
        private readonly LoggerInterface $logger,
        #[Autowire('%env(DEFAULT_URI)%')]
        private readonly string $defaultUri,
        #[Autowire(param: 'app.mailer.sender')]
        private readonly string $sender,
    ) {
    }

    /**
     * Aucun email si le compte est anonymisé (plus d'adresse de contact).
     */
    public function send(Order $order): void
    {
        $user = $order->getUser();
        $email = $user?->getEmail();
        if (null === $user || $user->isAnonymized() || null === $email) {
            $this->logger->info('Email d\'expédition non envoyé : compte anonymisé.', [
                'order' => $order->getId()->toRfc4122(),
                'reference' => $order->getReference(),
            ]);

            return;
        }

        $billing = $order->getBillingAddress();
        $message = (new TemplatedEmail())
            ->from(Address::create($this->sender))
            ->to(new Address($email, trim($billing->getFirstName().' '.$billing->getLastName())))
            ->subject(\sprintf('Votre commande %s a été expédiée', $order->getReference()))
            ->locale('fr')
            ->htmlTemplate('emails/order_shipped.html.twig')
            ->textTemplate('emails/order_shipped.txt.twig')
            ->context($this->context($order));

        $this->mailer->send($message);
    }

    /**
     * Contexte du gabarit : UNIQUEMENT scalaires et tableaux.
     *
     * @return array<string, mixed>
     */
    public function context(Order $order): array
    {
        $items = [];
        foreach ($order->getItems() as $item) {
            $items[] = ['name' => $item->getProductName(), 'quantity' => $item->getQuantity()];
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

        $carrier = $order->getCarrier();
        $trackingNumber = $order->getTrackingNumber();

        return [
            'reference' => $order->getReference(),
            'firstName' => $order->getBillingAddress()->getFirstName(),
            'shippedAt' => $order->getShippedAt()?->format(\DATE_ATOM),
            'carrierLabel' => $carrier?->label(),
            'trackingNumber' => $trackingNumber,
            'trackingUrl' => null !== $carrier && null !== $trackingNumber ? $carrier->trackingUrl($trackingNumber) : null,
            'items' => $items,
            'shippingAddress' => $shippingLines,
            'orderUrl' => $this->absoluteUrls()->generate('app_account_order_show', ['id' => $order->getId()->toRfc4122()], UrlGeneratorInterface::ABSOLUTE_URL),
        ];
    }

    /** Fondé sur DEFAULT_URI, jamais sur la requête courante (en-tête Host falsifiable). */
    private function absoluteUrls(): UrlGeneratorInterface
    {
        return new UrlGenerator($this->router->getRouteCollection(), RequestContext::fromUri($this->defaultUri));
    }
}
