<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\Order;
use App\Enum\OrderStatus;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Mailer\OrderShippedMailer;
use App\Order\OrderTransition;
use App\Order\OrderWorkflow;
use App\Shipping\Carrier;
use App\Shipping\ShipmentDetails;
use App\Tests\Support\IntegrationTestCase;
use App\Tests\Support\LitLesEmailsEnFile;
use Symfony\Bridge\Twig\Mime\BodyRenderer;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

/**
 * Email d'expédition : contexte sérialisable, mise en file dans la transaction de « ship », rendu, compte anonymisé.
 */
final class OrderShippedMailerTest extends IntegrationTestCase
{
    use LitLesEmailsEnFile;

    private function mailer(): OrderShippedMailer
    {
        return self::getContainer()->get(OrderShippedMailer::class);
    }

    private function commandeExpediee(): Order
    {
        $produit = ProductFactory::createOne(['name' => 'Violon ancien', 'stock' => 10]);

        return $this->passerCommande(UserFactory::createOne(['email' => 'client@exemple.test']), OrderStatus::Shipped, $produit, 2);
    }

    private function assertScalairesOuTableaux(mixed $valeur, string $chemin): void
    {
        if (\is_array($valeur)) {
            foreach ($valeur as $cle => $enfant) {
                $this->assertScalairesOuTableaux($enfant, $chemin.'.'.$cle);
            }

            return;
        }
        self::assertTrue(null === $valeur || \is_scalar($valeur), sprintf('« %s » doit être un scalaire ou un tableau.', $chemin));
    }

    public function testLeContexteNeContientQueDesScalairesEtDesTableaux(): void
    {
        $order = $this->commandeExpediee();

        $contexte = $this->mailer()->context($order);

        $this->assertScalairesOuTableaux($contexte, 'contexte');
        self::assertSame('Colissimo', $contexte['carrierLabel']);
        self::assertSame($order->getTrackingNumber(), $contexte['trackingNumber']);
        self::assertNull($contexte['trackingUrl']);
        self::assertSame([['name' => 'Violon ancien', 'quantity' => 2]], $contexte['items']);
    }

    public function testLUrlDeLaCommandeEstAbsolue(): void
    {
        $order = $this->commandeExpediee();

        $contexte = $this->mailer()->context($order);

        self::assertIsString($contexte['orderUrl']);
        self::assertStringStartsWith('http://localhost:8000/compte/commandes/', $contexte['orderUrl']);
        self::assertStringEndsWith($order->getId()->toRfc4122(), $contexte['orderUrl']);
    }

    public function testApresShipLEnveloppeAsyncContientLEmailAuClient(): void
    {
        $order = $this->commandeExpediee();

        $emails = array_values(array_filter($this->emailsEnFile(), static fn (TemplatedEmail $e): bool => 'emails/order_shipped.html.twig' === $e->getHtmlTemplate()));

        self::assertCount(1, $emails);
        self::assertSame('client@exemple.test', $emails[0]->getTo()[0]->getAddress());
        self::assertSame(sprintf('Votre commande %s a été expédiée', $order->getReference()), $emails[0]->getSubject());
        self::assertSame('Instruments de musique', $emails[0]->getFrom()[0]->getName());
    }

    public function testLeRenduContientReferenceNumeroEtTransporteur(): void
    {
        $order = $this->commandeExpediee();
        $email = null;
        foreach ($this->emailsEnFile() as $candidat) {
            if ('emails/order_shipped.html.twig' === $candidat->getHtmlTemplate()) {
                $email = $candidat;
            }
        }
        self::assertNotNull($email);
        $renderer = self::getContainer()->get('twig.mime_body_renderer');
        self::assertInstanceOf(BodyRenderer::class, $renderer);
        $renderer->render($email);

        foreach ([(string) $email->getHtmlBody(), (string) $email->getTextBody()] as $corps) {
            self::assertStringContainsString((string) $order->getReference(), $corps);
            self::assertStringContainsString((string) $order->getTrackingNumber(), $corps);
            self::assertStringContainsString('Colissimo', $corps);
            self::assertStringContainsString('Violon ancien', $corps);
        }
        self::assertStringContainsString(
            'href="http://localhost:8000/compte/commandes/'.$order->getId()->toRfc4122().'"',
            (string) $email->getHtmlBody(),
            'Le bouton du gabarit commun mène à la commande.',
        );
    }

    public function testUnCompteAnonymiseNeRecoitAucunEmail(): void
    {
        $order = $this->commandeExpediee();
        $avant = $this->nombreDEmailsEnFile();
        $utilisateur = $order->getUser();
        self::assertNotNull($utilisateur);
        (new \ReflectionProperty($utilisateur, 'anonymizedAt'))->setValue($utilisateur, new \DateTimeImmutable());

        $this->mailer()->send($order);

        self::assertSame($avant, $this->nombreDEmailsEnFile());
    }

    public function testUnShipAnnuleParUneExceptionNeLaisseAucunEmail(): void
    {
        $produit = ProductFactory::createOne(['stock' => 10]);
        $order = $this->passerCommande(null, OrderStatus::Paid, $produit, 1);
        $avant = $this->nombreDEmailsEnFile();

        $dispatcher = self::getContainer()->get(EventDispatcherInterface::class);
        $dispatcher->addListener('workflow.order_process.completed.ship', static function (): void {
            throw new \RuntimeException('Échec simulé après la mise en file.');
        }, -100);

        try {
            self::getContainer()->get(OrderWorkflow::class)->transition($order, OrderTransition::Ship, [ShipmentDetails::CONTEXT_KEY => new ShipmentDetails(Carrier::Colissimo, 'TEST0000009')]);
            self::fail('Une exception était attendue.');
        } catch (\RuntimeException) {
        }

        self::assertSame($avant, $this->nombreDEmailsEnFile(), 'Rollback : aucun email d\'expédition.');
    }
}
