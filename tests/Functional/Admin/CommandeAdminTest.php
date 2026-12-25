<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Entity\Order;
use App\Enum\OrderStatus;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Tests\Support\LitLesEmailsEnFile;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DomCrawler\Crawler;

final class CommandeAdminTest extends AdminWebTestCase
{
    use LitLesEmailsEnFile;

    private const RACINE = 'shipment_form';

    private function urlDetail(Order $order): string
    {
        return $this->urlAdmin('admin_commandes_detail', ['entityId' => $order->getId()->toRfc4122()]);
    }

    private function urlExpedier(Order $order): string
    {
        return $this->urlAdmin('admin_commandes_expedier', ['entityId' => $order->getId()->toRfc4122()]);
    }

    private function urlAnnuler(Order $order): string
    {
        return $this->urlAdmin('admin_commandes_annuler', ['entityId' => $order->getId()->toRfc4122()]);
    }

    private function sql(): \Doctrine\DBAL\Connection
    {
        return self::getContainer()->get(EntityManagerInterface::class)->getConnection();
    }

    private function jetonAnnulation(Order $order): string
    {
        return $this->jetonCsrfDeLaSession('admin-commande-annuler-'.$order->getId()->toRfc4122());
    }

    public function testIndexFiltreEtRecherche(): void
    {
        $payee = $this->passerCommande(null, OrderStatus::Paid);
        $attente = $this->passerCommande(null, OrderStatus::PendingPayment);
        $this->connecterAdmin();

        $crawler = $this->client->request('GET', $this->urlAdmin('admin_commandes_index'));
        self::assertResponseIsSuccessful();
        self::assertStringContainsString((string) $payee->getReference(), $crawler->text());
        self::assertStringContainsString((string) $attente->getReference(), $crawler->text());

        $crawler = $this->client->request('GET', $this->urlAdmin('admin_commandes_index', ['filters' => ['status' => ['comparison' => '=', 'value' => 'paid']]]));
        self::assertResponseIsSuccessful();
        self::assertStringContainsString((string) $payee->getReference(), $crawler->text());
        self::assertStringNotContainsString((string) $attente->getReference(), $crawler->text());

        $crawler = $this->client->request('GET', $this->urlAdmin('admin_commandes_index', ['query' => (string) $attente->getReference()]));
        self::assertResponseIsSuccessful();
        self::assertStringContainsString((string) $attente->getReference(), $crawler->text());
        self::assertStringNotContainsString((string) $payee->getReference(), $crawler->text());
    }

    public function testIndexExclutLesPaniers(): void
    {
        $panier = $this->passerCommande(null, OrderStatus::Cart);
        $this->connecterAdmin();

        $this->client->request('GET', $this->urlAdmin('admin_commandes_index'));
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('[data-id="'.$panier->getId()->toRfc4122().'"]');
        self::assertSelectorTextNotContains('body', $panier->getId()->toRfc4122());
    }

    public function testDetailAfficheLeSnapshotApresRenommageDuProduit(): void
    {
        $produit = ProductFactory::createOne(['slug' => 'luth-snap', 'name' => 'Luth ancien', 'priceExclVatInCents' => 1999, 'stock' => 10]);
        $order = $this->passerCommande(null, OrderStatus::Paid, $produit);
        $this->sql()->executeStatement("UPDATE product SET name = 'Luth renommé' WHERE slug = 'luth-snap'");
        $this->connecterAdmin();

        $this->client->request('GET', $this->urlDetail($order));
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Luth ancien');
        self::assertSelectorTextNotContains('body', 'Luth renommé');
        self::assertSelectorTextContains('body', 'Paiement simulé');
    }

    public function testBoutonsSelonLeStatut(): void
    {
        $payee = $this->passerCommande(null, OrderStatus::Paid);
        $attente = $this->passerCommande(null, OrderStatus::PendingPayment);
        $this->connecterAdmin();

        $crawler = $this->client->request('GET', $this->urlDetail($payee));
        self::assertSelectorExists('a.action-expedier');
        self::assertSelectorNotExists('.action-annuler');
        $this->assertAucunPaiementNiRemboursement($crawler);

        $crawler = $this->client->request('GET', $this->urlDetail($attente));
        self::assertSelectorNotExists('a.action-expedier');
        self::assertSelectorExists('form .action-annuler');
        $this->assertAucunPaiementNiRemboursement($crawler);
    }

    private function assertAucunPaiementNiRemboursement(Crawler $crawler): void
    {
        $actions = $crawler->filter('.page-actions')->count() > 0 ? $crawler->filter('.page-actions')->text() : $crawler->text();
        self::assertStringNotContainsString('Rembourser', $actions);
        self::assertStringNotContainsString('Payer', $actions);
    }

    public function testExpeditionAffichageDuFormulaire(): void
    {
        $order = $this->passerCommande(null, OrderStatus::Paid);
        $this->connecterAdmin();

        $this->client->request('GET', $this->urlExpedier($order));
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('select[name="'.self::RACINE.'[carrier]"]');
        self::assertSame(OrderStatus::Paid, $this->relireCommande($order->getId())->getStatus(), 'Le GET n\'écrit rien.');
    }

    public function testExpeditionValide(): void
    {
        $order = $this->passerCommande(null, OrderStatus::Paid);
        $avant = $this->nombreDEmailsEnFile();
        $this->connecterAdmin();

        $crawler = $this->client->request('GET', $this->urlExpedier($order));
        $this->soumettre($this->formulaire($crawler), self::RACINE, ['carrier' => 'colissimo', 'trackingNumber' => ' 6a 123 ']);

        self::assertResponseStatusCodeSame(303);
        self::assertStringContainsString('/admin/commandes/'.$order->getId()->toRfc4122(), (string) $this->client->getResponse()->headers->get('Location'));
        $relue = $this->relireCommande($order->getId());
        self::assertSame(OrderStatus::Shipped, $relue->getStatus());
        self::assertSame('6A123', $relue->getTrackingNumber());
        self::assertNotNull($relue->getShippedAt());
        self::assertSame($avant + 1, $this->nombreDEmailsEnFile());
        $emails = $this->emailsEnFile();
        self::assertNotSame([], $emails);
        self::assertStringContainsString((string) $order->getReference(), (string) $emails[count($emails) - 1]->getSubject());

        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'le client a été prévenu par email');
    }

    public function testNumeroInvalideOuVide(): void
    {
        $order = $this->passerCommande(null, OrderStatus::Paid);
        $avant = $this->nombreDEmailsEnFile();
        $this->connecterAdmin();

        foreach (['', 'a b', 'é@#!'] as $numero) {
            $crawler = $this->client->request('GET', $this->urlExpedier($order));
            $this->soumettre($this->formulaire($crawler), self::RACINE, ['carrier' => 'ups', 'trackingNumber' => $numero]);
            self::assertResponseStatusCodeSame(422, 'Numéro « '.$numero.' » : erreur attendue.');
            self::assertSame(OrderStatus::Paid, $this->relireCommande($order->getId())->getStatus());
        }
        self::assertSame($avant, $this->nombreDEmailsEnFile());
    }

    public function testExpeditionSansTransporteur(): void
    {
        $order = $this->passerCommande(null, OrderStatus::Paid);
        $this->connecterAdmin();

        $crawler = $this->client->request('GET', $this->urlExpedier($order));
        $this->soumettre($this->formulaire($crawler), self::RACINE, ['carrier' => '', 'trackingNumber' => 'ABCD1234']);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(OrderStatus::Paid, $this->relireCommande($order->getId())->getStatus());
    }

    public function testExpeditionRefuseeSurCommandeEnAttente(): void
    {
        $order = $this->passerCommande(null, OrderStatus::PendingPayment);
        $this->connecterAdmin();

        $this->client->request('GET', $this->urlExpedier($order));
        self::assertResponseStatusCodeSame(303);
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'Expédition impossible');
        self::assertSame(OrderStatus::PendingPayment, $this->relireCommande($order->getId())->getStatus());
    }

    public function testExpeditionRefuseeSiAdressesAnonymisees(): void
    {
        $order = $this->passerCommande(null, OrderStatus::Paid);
        $order->anonymizeAddresses(new \DateTimeImmutable());
        self::getContainer()->get(EntityManagerInterface::class)->flush();
        $this->connecterAdmin();

        $this->client->request('GET', $this->urlExpedier($order));
        self::assertResponseStatusCodeSame(303);
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'adresses de la commande sont anonymisées');
        self::assertSame(OrderStatus::Paid, $this->relireCommande($order->getId())->getStatus());
    }

    public function testExpeditionJetonInvalide(): void
    {
        $order = $this->passerCommande(null, OrderStatus::Paid);
        $avant = $this->nombreDEmailsEnFile();
        $this->connecterAdmin();

        $crawler = $this->client->request('GET', $this->urlExpedier($order));
        $this->soumettre($this->formulaire($crawler), self::RACINE, ['carrier' => 'colissimo', 'trackingNumber' => 'ABCD1234', '_token' => 'faux']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(OrderStatus::Paid, $this->relireCommande($order->getId())->getStatus());
        self::assertSame($avant, $this->nombreDEmailsEnFile());
    }

    public function testExpeditionSansEmailPourCompteAnonymise(): void
    {
        $order = $this->passerCommande(null, OrderStatus::Paid);
        $this->sql()->executeStatement('UPDATE `user` SET anonymized_at = NOW() WHERE id = UNHEX(?)', [str_replace('-', '', (string) $order->getUser()?->getId()->toRfc4122())]);
        $avant = $this->nombreDEmailsEnFile();
        $this->connecterAdmin();

        $crawler = $this->client->request('GET', $this->urlExpedier($order));
        $this->soumettre($this->formulaire($crawler), self::RACINE, ['carrier' => 'dhl', 'trackingNumber' => 'ABCD1234']);

        self::assertResponseStatusCodeSame(303);
        self::assertSame(OrderStatus::Shipped, $this->relireCommande($order->getId())->getStatus());
        self::assertSame($avant, $this->nombreDEmailsEnFile(), 'Aucun email pour un compte anonymisé.');
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'aucun email envoyé');
    }

    public function testAnnulationDUneCommandeEnAttente(): void
    {
        $order = $this->passerCommande(null, OrderStatus::PendingPayment);
        $this->connecterAdmin();

        $crawler = $this->client->request('GET', $this->urlDetail($order));
        $form = $crawler->filter('form .action-annuler')->closest('form')?->form() ?? self::fail('Formulaire d\'annulation introuvable.');
        $this->client->submit($form);

        self::assertResponseStatusCodeSame(303);
        self::assertSame(OrderStatus::Cancelled, $this->relireCommande($order->getId())->getStatus());
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'annulée');
    }

    public function testAnnulationRefuseeSurCommandePayee(): void
    {
        $order = $this->passerCommande(null, OrderStatus::Paid);
        $this->connecterAdmin();
        $this->client->request('GET', $this->urlDetail($order));

        $this->client->request('POST', $this->urlAnnuler($order), ['_token' => $this->jetonAnnulation($order)]);
        self::assertResponseStatusCodeSame(303);
        self::assertSame(OrderStatus::Paid, $this->relireCommande($order->getId())->getStatus());
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'Annulation impossible');
    }

    public function testLAnnulationDemandeConfirmationSansGestionnaireEnLigne(): void
    {
        $order = $this->passerCommande(null, OrderStatus::PendingPayment);
        $this->connecterAdmin();

        $crawler = $this->client->request('GET', $this->urlDetail($order));
        self::assertResponseIsSuccessful();

        $formulaire = $crawler->filter('button.action-annuler')->closest('form');
        self::assertNotNull($formulaire);
        self::assertSame('Annuler cette commande ? Cette action est définitive.', $formulaire->attr('data-confirm'));
        self::assertNull($formulaire->attr('onsubmit'));
        // Sans admin.js sur la page, l'action partirait sans confirmation.
        self::assertStringContainsString("import 'admin';", (string) $this->client->getResponse()->getContent());
    }

    public function testAnnulationJetonAbsentOuMauvais(): void
    {
        $order = $this->passerCommande(null, OrderStatus::PendingPayment);
        $autre = $this->passerCommande(null, OrderStatus::PendingPayment);
        $this->connecterAdmin();
        $this->client->request('GET', $this->urlDetail($order));

        $this->client->request('POST', $this->urlAnnuler($order));
        self::assertResponseStatusCodeSame(403, 'Jeton absent.');

        $this->client->request('POST', $this->urlAnnuler($order), ['_token' => $this->jetonCsrfDeLaSession('admin-commande-annuler-'.$autre->getId()->toRfc4122())]);
        self::assertResponseStatusCodeSame(403, 'Jeton d\'une autre commande.');

        $this->client->request('POST', $this->urlAnnuler($order), ['_token' => $this->jetonCsrfDeLaSession('admin-expedition-'.$order->getId()->toRfc4122())]);
        self::assertResponseStatusCodeSame(403, 'Jeton d\'une autre action.');

        self::assertSame(OrderStatus::PendingPayment, $this->relireCommande($order->getId())->getStatus());
    }

    public function testAnnulationEnGetRenvoie405(): void
    {
        $order = $this->passerCommande(null, OrderStatus::PendingPayment);
        $this->connecterAdmin();

        $this->client->request('GET', $this->urlAnnuler($order));
        self::assertResponseStatusCodeSame(405);
        self::assertSame(OrderStatus::PendingPayment, $this->relireCommande($order->getId())->getStatus());
    }

    public function testAccesInterdit(): void
    {
        $order = $this->passerCommande(null, OrderStatus::Paid);
        $urls = [
            ['GET', $this->urlAdmin('admin_commandes_index')],
            ['GET', $this->urlDetail($order)],
            ['GET', $this->urlExpedier($order)],
            ['POST', $this->urlExpedier($order)],
            ['POST', $this->urlAnnuler($order)],
        ];

        $this->connecter(UserFactory::createOne(['roles' => []]));
        foreach ($urls as [$methode, $url]) {
            $this->client->request($methode, $url);
            self::assertResponseStatusCodeSame(403, $methode.' '.$url);
        }

        $this->client->getCookieJar()->clear();
        foreach ($urls as [$methode, $url]) {
            $this->client->request($methode, $url);
            self::assertResponseRedirects('/connexion', null, $methode.' '.$url);
        }
    }

    public function testEcritureEnDirectRefusee(): void
    {
        $order = $this->passerCommande(null, OrderStatus::Paid);
        $this->connecterAdmin();
        $id = $order->getId()->toRfc4122();

        foreach (['edit', 'new', 'delete'] as $action) {
            $this->client->request('GET', $this->urlAdmin('admin_commandes_'.$action, 'new' === $action ? [] : ['entityId' => $id]));
            self::assertContains($this->client->getResponse()->getStatusCode(), [403, 404, 405], 'Action '.$action.' non refusée.');
        }
        self::assertSame(1, (int) $this->sql()->fetchOne('SELECT COUNT(*) FROM orders'));
        self::assertSame(OrderStatus::Paid, $this->relireCommande($order->getId())->getStatus());
    }
}
