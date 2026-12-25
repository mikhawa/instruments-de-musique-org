<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Entity\User;
use App\Enum\OrderStatus;
use App\Factory\UserFactory;
use App\Security\AdminRoleChangeResult;
use App\Security\AdminRoleManager;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Uuid;

final class UtilisateurAdminTest extends AdminWebTestCase
{
    private function sql(): Connection
    {
        return self::getContainer()->get(EntityManagerInterface::class)->getConnection();
    }

    private function urlDetail(User $user): string
    {
        return $this->urlAdmin('admin_utilisateurs_detail', ['entityId' => $user->getId()->toRfc4122()]);
    }

    private function urlAction(string $action, User $user): string
    {
        return $this->urlAdmin('admin_utilisateurs_'.$action, ['entityId' => $user->getId()->toRfc4122()]);
    }

    private function jeton(string $action, User $user): string
    {
        return $this->jetonCsrfDeLaSession('admin-utilisateur-'.$action.'-'.$user->getId()->toRfc4122());
    }

    private function poster(string $action, User $cible): void
    {
        $this->client->request('GET', $this->urlDetail($cible));
        $this->client->request('POST', $this->urlAction($action, $cible), ['_token' => $this->jeton($action, $cible)]);
    }

    private function relire(User $user): User
    {
        return $this->em()->find(User::class, $user->getId()) ?? self::fail('Utilisateur introuvable.');
    }

    private function estAdmin(User $user): bool
    {
        return \in_array('ROLE_ADMIN', $this->relire($user)->getRoles(), true);
    }

    public function testListeEtDetailSansHachage(): void
    {
        $client = UserFactory::new()->avecMotDePasse('secret-test-2026')->create(['email' => 'cliente@example.test']);
        $this->connecterAdmin();

        $crawler = $this->client->request('GET', $this->urlAdmin('admin_utilisateurs_index'));
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('cliente@example.test', $crawler->text());
        $contenus = [(string) $this->client->getResponse()->getContent()];

        $this->client->request('GET', $this->urlDetail($client));
        self::assertResponseIsSuccessful();
        $contenus[] = (string) $this->client->getResponse()->getContent();

        foreach ($contenus as $contenu) {
            self::assertStringNotContainsString('$2y$', $contenu);
            self::assertStringNotContainsString('$argon', $contenu);
            self::assertStringNotContainsString('mot-de-passe-factice', $contenu);
        }
    }

    public function testRechercheEtFiltres(): void
    {
        UserFactory::createOne(['email' => 'recherche-ok@example.test', 'lastName' => 'Zorglub']);
        UserFactory::createOne(['email' => 'autre@example.test', 'lastName' => 'Durand']);
        $anonyme = UserFactory::createOne(['email' => 'anonyme-x@anonyme.invalid']);
        $this->sql()->executeStatement('UPDATE `user` SET anonymized_at = NOW() WHERE id = UNHEX(?)', [str_replace('-', '', $anonyme->getId()->toRfc4122())]);
        $admin = $this->connecterAdmin();

        $crawler = $this->client->request('GET', $this->urlAdmin('admin_utilisateurs_index', ['query' => 'Zorglub']));
        self::assertStringContainsString('recherche-ok@example.test', $crawler->text());
        self::assertStringNotContainsString('autre@example.test', $crawler->text());

        $crawler = $this->client->request('GET', $this->urlAdmin('admin_utilisateurs_index', ['filters' => ['roles' => 'admins']]));
        self::assertResponseIsSuccessful();
        self::assertStringContainsString((string) $admin->getEmail(), $crawler->text());
        self::assertStringNotContainsString('autre@example.test', $crawler->text());

        $crawler = $this->client->request('GET', $this->urlAdmin('admin_utilisateurs_index', ['filters' => ['anonymizedAt' => 'not_null']]));
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('anonyme-x@anonyme.invalid', $crawler->text());
        self::assertStringNotContainsString('autre@example.test', $crawler->text());
    }

    public function testLienVersLesCommandesDuClient(): void
    {
        $client = UserFactory::createOne();
        $commande = $this->passerCommande($client, OrderStatus::Paid);
        $this->passerCommande(null, OrderStatus::Paid);
        $this->connecterAdmin();
        $this->em(); // collections `orders` des entités de test périmées : état neuf comme en production

        $crawler = $this->client->request('GET', $this->urlAdmin('admin_utilisateurs_index', ['query' => (string) $client->getEmail()]));
        $lien = $crawler->filter('a[href*="/admin/commandes"]')->reduce(static fn ($n): bool => str_contains((string) $n->attr('href'), 'filters'));
        self::assertCount(1, $lien);

        $crawler = $this->client->request('GET', (string) $lien->attr('href'));
        self::assertResponseIsSuccessful();
        self::assertStringContainsString((string) $commande->getReference(), $crawler->text());
        self::assertCount(1, $crawler->filter('tr[data-id]'));
    }

    public function testEcritureEnDirectRefusee(): void
    {
        $client = UserFactory::createOne();
        $this->connecterAdmin();
        $avant = (int) $this->sql()->fetchOne('SELECT COUNT(*) FROM `user`');

        foreach (['edit', 'new', 'delete'] as $action) {
            $this->client->request('GET', $this->urlAdmin('admin_utilisateurs_'.$action, 'new' === $action ? [] : ['entityId' => $client->getId()->toRfc4122()]));
            self::assertContains($this->client->getResponse()->getStatusCode(), [403, 404, 405], 'Action '.$action.' non refusée.');
        }
        self::assertSame($avant, (int) $this->sql()->fetchOne('SELECT COUNT(*) FROM `user`'));
        self::assertSame($client->getEmail(), $this->relire($client)->getEmail());
    }

    public function testPromotionDonneAccesALAdmin(): void
    {
        $client = UserFactory::createOne();
        $this->connecterAdmin();

        $this->poster('promouvoir', $client);
        self::assertResponseStatusCodeSame(303);
        self::assertTrue($this->estAdmin($client));

        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'désormais administrateur');

        $this->client->getCookieJar()->clear();
        $this->client->loginUser($this->relire($client));
        $this->client->request('GET', $this->urlAdmin('admin_utilisateurs_index'));
        self::assertResponseIsSuccessful();
    }

    public function testBoutonsSelonLeProfil(): void
    {
        $client = UserFactory::createOne();
        $autreAdmin = UserFactory::createOne(['roles' => ['ROLE_ADMIN']]);
        $moi = $this->connecterAdmin();

        $this->client->request('GET', $this->urlDetail($client));
        self::assertSelectorExists('.action-promouvoir');
        self::assertSelectorExists('.action-anonymiser');
        self::assertSelectorNotExists('.action-retirer');

        $this->client->request('GET', $this->urlDetail($autreAdmin));
        self::assertSelectorNotExists('.action-promouvoir');
        self::assertSelectorNotExists('.action-anonymiser');
        self::assertSelectorExists('.action-retirer');

        $this->client->request('GET', $this->urlDetail($moi));
        self::assertSelectorNotExists('.action-promouvoir');
        self::assertSelectorNotExists('.action-anonymiser');
        self::assertSelectorNotExists('.action-retirer');
    }

    public function testLesActionsDemandentConfirmationSansGestionnaireEnLigne(): void
    {
        $client = UserFactory::createOne();
        $autreAdmin = UserFactory::createOne(['roles' => ['ROLE_ADMIN']]);
        $this->connecterAdmin();

        foreach ([
            [$client, 'promouvoir', 'Promouvoir ce compte administrateur ?'],
            [$client, 'anonymiser', 'Anonymisation irréversible ; les commandes non payées seront annulées. Continuer ?'],
            [$autreAdmin, 'retirer', 'Retirer le rôle administrateur à ce compte ?'],
        ] as [$cible, $action, $message]) {
            $crawler = $this->client->request('GET', $this->urlDetail($cible));
            $formulaire = $crawler->filter('button.action-'.$action)->closest('form');
            self::assertNotNull($formulaire);
            self::assertSame($message, $formulaire->attr('data-confirm'), $action);
            self::assertNull($formulaire->attr('onsubmit'), $action);
            self::assertStringContainsString("import 'admin';", (string) $this->client->getResponse()->getContent());
        }
    }

    public function testRetraitSurSoiMemeRefuse(): void
    {
        $moi = $this->connecterAdmin();
        UserFactory::createOne(['roles' => ['ROLE_ADMIN']]);

        $this->poster('retirer', $moi);
        self::assertResponseStatusCodeSame(303);
        self::assertTrue($this->estAdmin($moi));
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'propre rôle administrateur');
    }

    public function testRetraitDUnAutreAdministrateur(): void
    {
        $autre = UserFactory::createOne(['roles' => ['ROLE_ADMIN']]);
        $this->connecterAdmin();

        $this->poster('retirer', $autre);
        self::assertResponseStatusCodeSame(303);
        self::assertFalse($this->estAdmin($autre));

        $this->client->getCookieJar()->clear();
        $this->client->loginUser($this->relire($autre));
        $this->client->request('GET', $this->urlAdmin('admin_utilisateurs_index'));
        self::assertResponseStatusCodeSame(403);
    }

    public function testDernierAdministrateurParLeService(): void
    {
        $unique = UserFactory::createOne(['roles' => ['ROLE_ADMIN']]);
        $manager = self::getContainer()->get(AdminRoleManager::class);

        self::assertSame(AdminRoleChangeResult::LastAdmin, $manager->revoke($unique, null));
        self::assertTrue($this->estAdmin($unique));
    }

    public function testAnonymisationDUnClientAvecCommandeEnAttente(): void
    {
        $client = UserFactory::createOne(['email' => 'a-anonymiser@example.test']);
        $commande = $this->passerCommande($client, OrderStatus::PendingPayment);
        $this->connecterAdmin();

        $this->poster('anonymiser', $client);
        self::assertResponseStatusCodeSame(303);

        $relu = $this->relire($client);
        self::assertTrue($relu->isAnonymized());
        self::assertNotSame('a-anonymiser@example.test', $relu->getEmail());
        $order = $this->relireCommande($commande->getId());
        self::assertSame(OrderStatus::Cancelled, $order->getStatus());
        self::assertNotNull($order->getAddressesAnonymizedAt());

        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'Compte anonymisé');
    }

    public function testAnonymisationForgeeDUnAdministrateurOuDeSoi(): void
    {
        $autreAdmin = UserFactory::createOne(['roles' => ['ROLE_ADMIN']]);
        $moi = $this->connecterAdmin();

        foreach ([$autreAdmin, $moi] as $cible) {
            $this->poster('anonymiser', $cible);
            self::assertResponseStatusCodeSame(303);
            self::assertFalse($this->relire($cible)->isAnonymized());
            $this->client->followRedirect();
            self::assertSelectorTextContains('body', 'Anonymisation refusée');
        }
    }

    public function testPromotionForgeeDUnCompteAnonymise(): void
    {
        $client = UserFactory::createOne();
        $this->sql()->executeStatement('UPDATE `user` SET anonymized_at = NOW() WHERE id = UNHEX(?)', [str_replace('-', '', $client->getId()->toRfc4122())]);
        $this->connecterAdmin();

        $this->poster('promouvoir', $client);
        self::assertResponseStatusCodeSame(303);
        self::assertFalse($this->estAdmin($client));
    }

    public function testCsrfAbsentOuMauvais(): void
    {
        $client = UserFactory::createOne();
        $autre = UserFactory::createOne();
        $this->connecterAdmin();
        $this->client->request('GET', $this->urlDetail($client));

        foreach (['promouvoir', 'retirer', 'anonymiser'] as $action) {
            $this->client->request('POST', $this->urlAction($action, $client));
            self::assertResponseStatusCodeSame(403, $action.' sans jeton.');

            $this->client->request('POST', $this->urlAction($action, $client), ['_token' => $this->jeton($action, $autre)]);
            self::assertResponseStatusCodeSame(403, $action.' jeton d\'un autre compte.');
        }
        $this->client->request('POST', $this->urlAction('anonymiser', $client), ['_token' => $this->jeton('promouvoir', $client)]);
        self::assertResponseStatusCodeSame(403);

        $relu = $this->relire($client);
        self::assertFalse($relu->isAnonymized());
        self::assertFalse($this->estAdmin($client));
    }

    public function testActionEnGetRenvoie405(): void
    {
        $client = UserFactory::createOne();
        $this->connecterAdmin();

        $this->client->request('GET', $this->urlAction('anonymiser', $client));
        self::assertResponseStatusCodeSame(405);
    }

    public function testAccesInterdit(): void
    {
        $client = UserFactory::createOne();
        $urls = [
            ['GET', $this->urlAdmin('admin_utilisateurs_index')],
            ['GET', $this->urlDetail($client)],
            ['POST', $this->urlAction('promouvoir', $client)],
            ['POST', $this->urlAction('retirer', $client)],
            ['POST', $this->urlAction('anonymiser', $client)],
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
        self::assertFalse($this->relire($client)->isAnonymized());
        self::assertInstanceOf(Uuid::class, $client->getId());
    }
}
