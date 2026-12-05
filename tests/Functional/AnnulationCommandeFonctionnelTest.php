<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Order;
use App\Entity\User;
use App\Enum\OrderStatus;
use App\Factory\UserFactory;
use App\Tests\Support\CommandeWebTestCase;

/**
 * Annulation par le client d'une commande en attente de paiement.
 */
final class AnnulationCommandeFonctionnelTest extends CommandeWebTestCase
{
    private function urlDetail(Order $order): string
    {
        return '/compte/commandes/'.$order->getId()->toRfc4122();
    }

    private function urlAnnulation(Order $order): string
    {
        return $this->urlDetail($order).'/annuler';
    }

    private function jetonDansLaPage(Order $order): string
    {
        $crawler = $this->client->request('GET', $this->urlDetail($order));

        return (string) $crawler->filter('form[action$="/annuler"] input[name="_token"]')->attr('value');
    }

    /**
     * @return array{User, Order}
     */
    private function proprietaireEtCommande(OrderStatus $etat = OrderStatus::PendingPayment): array
    {
        $proprietaire = UserFactory::createOne();
        $order = $this->passerCommande($proprietaire, $etat);
        $this->connecter($proprietaire);

        return [$proprietaire, $order];
    }

    public function testLeProprietaireAnnuleDepuisLeDetail(): void
    {
        [, $order] = $this->proprietaireEtCommande();
        $jeton = $this->jetonDansLaPage($order);

        $this->client->request('POST', $this->urlAnnulation($order), ['_token' => $jeton]);

        self::assertResponseRedirects($this->urlDetail($order));
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-success', 'annulée');
        self::assertSame(OrderStatus::Cancelled, $this->relireCommande($order->getId())->getStatus());
        self::assertSelectorNotExists('form[action$="/annuler"]', 'Le bouton d\'annulation a disparu.');
    }

    public function testLeBoutonEstAussiSurLaListe(): void
    {
        $this->proprietaireEtCommande();

        $this->client->request('GET', '/compte/commandes');

        self::assertSelectorExists('.cart-table form[action$="/annuler"] button', 'Bouton d\'annulation attendu sur la ligne de la liste.');
    }

    public function testUnJetonAnnuleBienQuandIlEstValide(): void
    {
        [, $order] = $this->proprietaireEtCommande();
        $this->client->request('GET', '/compte');

        $this->client->request('POST', $this->urlAnnulation($order), ['_token' => $this->jetonCsrfDeLaSession('commande-annuler-'.$order->getId())]);

        self::assertResponseRedirects($this->urlDetail($order));
        self::assertSame(OrderStatus::Cancelled, $this->relireCommande($order->getId())->getStatus(), 'Garde-fou du test : le jeton fabriqué est reconnu par l\'application.');
    }

    public function testUnAutreClientRecoitUne404MemeAvecUnJetonValide(): void
    {
        $order = $this->passerCommande();
        $this->connecter();
        $this->client->request('GET', '/compte');

        $this->client->request('POST', $this->urlAnnulation($order), ['_token' => $this->jetonCsrfDeLaSession('commande-annuler-'.$order->getId())]);

        self::assertResponseStatusCodeSame(404);
        self::assertSame(OrderStatus::PendingPayment, $this->relireCommande($order->getId())->getStatus());
    }

    public function testUnAdminRecoitUne404MemeAvecUnJetonValide(): void
    {
        $order = $this->passerCommande();
        $this->connecter(null, ['ROLE_ADMIN']);
        $this->client->request('GET', '/compte');

        $this->client->request('POST', $this->urlAnnulation($order), ['_token' => $this->jetonCsrfDeLaSession('commande-annuler-'.$order->getId())]);

        self::assertResponseStatusCodeSame(404, 'ORDER_CANCEL est réservé au propriétaire.');
        self::assertSame(OrderStatus::PendingPayment, $this->relireCommande($order->getId())->getStatus());
    }

    public function testCommandePayeeSansBoutonEtPostForceRefuseAvecMessage(): void
    {
        [, $order] = $this->proprietaireEtCommande(OrderStatus::Paid);
        $this->client->request('GET', $this->urlDetail($order));
        self::assertSelectorNotExists('form[action$="/annuler"]', 'Pas de bouton sur une commande payée.');

        $this->client->request('POST', $this->urlAnnulation($order), ['_token' => $this->jetonCsrfDeLaSession('commande-annuler-'.$order->getId())]);

        self::assertResponseRedirects($this->urlDetail($order));
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-danger', 'ne peut plus être annulée');
        self::assertSame(OrderStatus::Paid, $this->relireCommande($order->getId())->getStatus());
    }

    public function testJetonAbsentOuInvalideDonne403(): void
    {
        [, $order] = $this->proprietaireEtCommande();

        $this->client->request('POST', $this->urlAnnulation($order));
        self::assertResponseStatusCodeSame(403, 'Sans jeton.');
        $this->client->request('POST', $this->urlAnnulation($order), ['_token' => 'invalide']);
        self::assertResponseStatusCodeSame(403, 'Avec un jeton invalide.');

        self::assertSame(OrderStatus::PendingPayment, $this->relireCommande($order->getId())->getStatus());
    }

    public function testDoubleClicUneSeuleAnnulation(): void
    {
        [, $order] = $this->proprietaireEtCommande();
        $jeton = $this->jetonDansLaPage($order);

        $this->client->request('POST', $this->urlAnnulation($order), ['_token' => $jeton]);
        self::assertResponseRedirects($this->urlDetail($order));
        $apresLePremier = $this->relireCommande($order->getId())->getUpdatedAt();

        $this->client->request('POST', $this->urlAnnulation($order), ['_token' => $jeton]);
        self::assertResponseRedirects($this->urlDetail($order), null, 'Pas d\'erreur 500 au second clic.');
        $this->client->followRedirect();

        self::assertSelectorTextContains('.alert-info', 'déjà annulée');
        $relue = $this->relireCommande($order->getId());
        self::assertSame(OrderStatus::Cancelled, $relue->getStatus());
        self::assertEquals($apresLePremier, $relue->getUpdatedAt(), 'Le second clic ne produit aucune nouvelle transition.');
    }

    public function testAnonymeRedirigeVersLaConnexion(): void
    {
        $order = $this->passerCommande();

        $this->client->request('POST', $this->urlAnnulation($order), ['_token' => 'x']);

        self::assertResponseRedirects('/connexion');
        self::assertInstanceOf(User::class, $order->getUser());
    }
}
