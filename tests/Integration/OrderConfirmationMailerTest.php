<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\Order;
use App\Enum\OrderStatus;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Mailer\OrderConfirmationMailer;
use App\Tests\Support\IntegrationTestCase;
use App\Tests\Support\LitLesEmailsEnFile;
use App\Twig\MoneyExtension;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bridge\Twig\Mime\BodyRenderer;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;

/**
 * Email de confirmation : contexte sérialisable, montants figés, rendu des gabarits (HTML et texte).
 */
final class OrderConfirmationMailerTest extends IntegrationTestCase
{
    use LitLesEmailsEnFile;

    private function mailer(): OrderConfirmationMailer
    {
        return self::getContainer()->get(OrderConfirmationMailer::class);
    }

    private function money(int $centimes): string
    {
        return (new MoneyExtension())->format($centimes);
    }

    /**
     * Commande de 2 produits à 1999 HT (21 %), port 990 HT : lignes 3998 HT + 840 TVA, port 990 HT + 208 TVA.
     */
    private function commandePayee(string $nom = 'Violon ancien'): Order
    {
        $produit = ProductFactory::createOne(['name' => $nom, 'priceExclVatInCents' => 1999, 'stock' => 10]);

        return $this->passerCommande(UserFactory::createOne(['email' => 'client@exemple.test']), OrderStatus::Paid, $produit, 2);
    }

    private function assertScalairesOuTableaux(mixed $valeur, string $chemin): void
    {
        if (\is_array($valeur)) {
            foreach ($valeur as $cle => $enfant) {
                $this->assertScalairesOuTableaux($enfant, $chemin.'.'.$cle);
            }

            return;
        }
        self::assertTrue(null === $valeur || \is_scalar($valeur), sprintf('« %s » doit être un scalaire ou un tableau (sérialisable), %s trouvé.', $chemin, get_debug_type($valeur)));
    }

    public function testLeContexteNeContientQueDesScalairesEtDesTableaux(): void
    {
        $contexte = $this->mailer()->context($this->commandePayee());

        $this->assertScalairesOuTableaux($contexte, 'contexte');
    }

    public function testLeContexteSerialiseSansEntiteNiProxy(): void
    {
        $contexte = $this->mailer()->context($this->commandePayee());

        $serialise = serialize($contexte);

        self::assertStringNotContainsString('App\\Entity', $serialise, 'Aucune entité dans le contexte.');
        self::assertStringNotContainsString('Proxies', $serialise, 'Aucun proxy Doctrine dans le contexte.');
        self::assertSame($contexte, unserialize($serialise), 'Le contexte survit à un aller-retour.');
    }

    public function testLeContexteReprendLesMontantsFigesEnCentimes(): void
    {
        $order = $this->commandePayee();

        $contexte = $this->mailer()->context($order);

        self::assertSame($order->getReference(), $contexte['reference']);
        self::assertSame($order->getBillingAddress()->getFirstName(), $contexte['firstName'], 'Le prénom vient du snapshot de facturation.');
        self::assertSame(4988, $contexte['totalExclVatInCents'], 'HT = 3998 + 990.');
        self::assertSame(1048, $contexte['totalVatInCents'], 'TVA = 840 + 208.');
        self::assertSame(6036, $contexte['totalInclVatInCents']);
        self::assertSame(1198, $contexte['shippingInclVatInCents'], 'Port TTC = 990 + 208.');
        self::assertIsArray($contexte['items']);
        self::assertSame(1999, $contexte['items'][0]['unitPriceExclVatInCents']);
        self::assertSame(4838, $contexte['items'][0]['lineTotalInclVatInCents']);
    }

    public function testLEmailMisEnFileEstUnTemplatedEmailNonRenduVersLeBonDestinataire(): void
    {
        $order = $this->commandePayee();

        $emails = $this->emailsEnFile();

        self::assertCount(1, $emails);
        self::assertSame('client@exemple.test', $emails[0]->getTo()[0]->getAddress());
        self::assertSame('Instruments de musique', $emails[0]->getFrom()[0]->getName());
        self::assertSame(sprintf('Confirmation de votre commande %s', $order->getReference()), $emails[0]->getSubject());
        self::assertSame('emails/order_confirmation.html.twig', $emails[0]->getHtmlTemplate());
        self::assertSame('emails/order_confirmation.txt.twig', $emails[0]->getTextTemplate());
    }

    private function rendu(): TemplatedEmail
    {
        $emails = $this->emailsEnFile();
        self::assertCount(1, $emails);
        $renderer = self::getContainer()->get('twig.mime_body_renderer');
        self::assertInstanceOf(BodyRenderer::class, $renderer);
        $renderer->render($emails[0]);

        return $emails[0];
    }

    public function testLeRenduHtmlAffichePrixViaMoneyEtLaMentionAucunDebitReel(): void
    {
        $order = $this->commandePayee();

        $html = (string) $this->rendu()->getHtmlBody();

        self::assertStringContainsString((string) $order->getReference(), $html);
        self::assertStringContainsString('aucun débit réel', $html, 'Mention du paiement simulé.');
        foreach ([1999, 4838, 1198, 4988, 1048, 6036] as $centimes) {
            self::assertStringContainsString($this->money($centimes), $html, sprintf('Montant %d centimes affiché via « money ».', $centimes));
        }
        self::assertStringContainsString(htmlspecialchars($order->getBillingAddress()->getFirstName(), \ENT_QUOTES), $html, 'Prénom échappé comme Twig le fait.');
        self::assertStringContainsString('/compte/commandes/'.$order->getId()->toRfc4122(), $html, 'Lien absolu vers la commande.');
        self::assertMatchesRegularExpression('#https?://[^"]+/compte/commandes/#', $html);
    }

    public function testLeRenduTexteContientLesMemesInformations(): void
    {
        $order = $this->commandePayee();

        $texte = (string) $this->rendu()->getTextBody();

        self::assertStringContainsString((string) $order->getReference(), $texte);
        self::assertStringContainsString('aucun débit réel', $texte);
        self::assertStringContainsString('Total TTC : '.$this->money(6036), $texte);
        self::assertStringContainsString('Violon ancien x 2 : '.$this->money(4838).' TTC', $texte);
        self::assertStringContainsString('12 rue de la Musique', $texte, 'Adresse de livraison figée.');
    }

    public function testLeNomDuProduitEstUnSnapshotMemeSiLeProduitChangeApresLEnvoi(): void
    {
        $order = $this->commandePayee('Violon ancien');
        $this->connection()->executeStatement("UPDATE product SET name = 'Nom modifié', price_excl_vat_in_cents = 99999");

        $html = (string) $this->rendu()->getHtmlBody();

        self::assertStringContainsString('Violon ancien', $html);
        self::assertStringNotContainsString('Nom modifié', $html);
        self::assertStringContainsString($this->money(6036), $html, 'Les montants sont ceux de l\'achat.');
        self::assertNotNull($order->getReference());
    }

    public function testUnCompteAnonymiseSansEmailNePeutPasRecevoirLaConfirmation(): void
    {
        $order = $this->commandePayee();
        $utilisateur = $order->getUser();
        self::assertNotNull($utilisateur);
        $reflexion = new \ReflectionProperty($utilisateur, 'email');
        $reflexion->setValue($utilisateur, null);

        $this->expectException(\LogicException::class);
        $this->mailer()->send($order);
    }

    public function testLeContexteIndiqueLaPasserelleDePaiement(): void
    {
        $contexte = $this->mailer()->context($this->commandePayee());

        self::assertSame('fake', $contexte['paymentGateway']);
    }

    public function testLOrderUrlPartDeDefaultUriEtNonDeLaRequeteCourante(): void
    {
        $order = $this->commandePayee();

        $contexte = $this->mailer()->context($order);

        self::assertIsString($contexte['orderUrl']);
        self::assertStringStartsWith('http://localhost:8000/compte/commandes/', $contexte['orderUrl']);
        self::assertStringEndsWith($order->getId()->toRfc4122(), $contexte['orderUrl']);
    }

    /**
     * @return iterable<string, array{?string, bool}>
     */
    public static function passerellesEtMention(): iterable
    {
        yield 'fake' => ['fake', true];
        yield 'autre passerelle' => ['stripe', false];
        yield 'aucune passerelle' => [null, false];
    }

    #[DataProvider('passerellesEtMention')]
    public function testLaMentionAucunDebitReelNApparaitQuePourLaPasserelleFactice(?string $passerelle, bool $mentionAttendue): void
    {
        $contexte = $this->mailer()->context($this->commandePayee());
        $contexte['paymentGateway'] = $passerelle;
        $twig = self::getContainer()->get('twig');

        $html = $twig->render('emails/order_confirmation.html.twig', $contexte + ['email' => null]);
        $texte = $twig->render('emails/order_confirmation.txt.twig', $contexte + ['email' => null]);

        self::assertSame($mentionAttendue, str_contains($html, 'aucun débit réel'), 'Corps HTML.');
        self::assertSame($mentionAttendue, str_contains($texte, 'aucun débit réel'), 'Corps texte.');
    }
}
