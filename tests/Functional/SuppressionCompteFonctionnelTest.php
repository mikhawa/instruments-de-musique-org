<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\User;
use App\Enum\OrderStatus;
use App\Factory\UserFactory;
use App\Tests\Support\CommandeWebTestCase;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Suppression (anonymisation) du compte par le client.
 */
final class SuppressionCompteFonctionnelTest extends CommandeWebTestCase
{
    private const string MOT_DE_PASSE = 'un-mot-de-passe-solide-2026';

    /**
     * @param list<string> $roles
     */
    private function seConnecterAvecMotDePasse(string $email, array $roles = []): User
    {
        $user = UserFactory::new()->avecMotDePasse(self::MOT_DE_PASSE)->create(['email' => $email, 'roles' => $roles]);
        $this->connecter($user);

        return $user;
    }

    private function relireUtilisateur(User $user): User
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return $em->find(User::class, $user->getId()) ?? self::fail('Utilisateur introuvable.');
    }

    private function soumettre(string $motDePasse): void
    {
        $this->client->request('GET', '/compte/supprimer');
        $this->client->submitForm('Supprimer définitivement mon compte', [
            'account_deletion_form[currentPassword]' => $motDePasse,
            'account_deletion_form[confirm]' => true,
        ]);
    }

    public function testLeBoutonDeConfirmationEstExplicitementDestructif(): void
    {
        $this->seConnecterAvecMotDePasse('client@example.test');

        $this->client->request('GET', '/compte/supprimer');

        self::assertSelectorTextSame('button.btn-danger[type="submit"]', 'Supprimer définitivement mon compte', 'Le bouton dit ce qu\'il détruit et porte le style destructif.');
        self::assertSelectorExists('form input[name="_token"]', 'Le jeton CSRF est conservé.');
    }

    public function testMauvaisMotDePasseLaisseLeCompteIntact(): void
    {
        $user = $this->seConnecterAvecMotDePasse('client@example.test');

        $this->soumettre('mauvais-mot-de-passe');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Mot de passe incorrect');
        $relu = $this->relireUtilisateur($user);
        self::assertFalse($relu->isAnonymized());
        self::assertSame('client@example.test', $relu->getEmail());
    }

    public function testSuccesAnonymiseDeconnecteEtAnnuleLesCommandesEnAttente(): void
    {
        $user = $this->seConnecterAvecMotDePasse('client@example.test');
        $enAttente = $this->passerCommande($user, OrderStatus::PendingPayment);
        $payee = $this->passerCommande($user, OrderStatus::Paid);

        $this->soumettre(self::MOT_DE_PASSE);

        self::assertResponseRedirects('/');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-success', 'Votre compte a été supprimé');
        $relu = $this->relireUtilisateur($user);
        self::assertTrue($relu->isAnonymized());
        self::assertStringEndsWith('@anonyme.invalid', (string) $relu->getEmail());
        self::assertSame(OrderStatus::Cancelled, $this->relireCommande($enAttente->getId())->getStatus(), 'La commande en attente est annulée.');
        self::assertSame(OrderStatus::Paid, $this->relireCommande($payee->getId())->getStatus(), 'La commande payée est conservée.');

        $this->client->request('GET', '/compte');
        self::assertResponseRedirects('/connexion', null, 'La session est fermée.');
    }

    public function testReconnexionAvecLAncienEmailRefusee(): void
    {
        $this->seConnecterAvecMotDePasse('client@example.test');
        $this->soumettre(self::MOT_DE_PASSE);

        $this->client->request('GET', '/connexion');
        $this->client->submitForm('Se connecter', ['_username' => 'client@example.test', '_password' => self::MOT_DE_PASSE]);

        self::assertResponseRedirects('/connexion');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-error', 'Identifiants invalides.');
    }

    public function testUnAdminNePeutPasSupprimerSonCompte(): void
    {
        $admin = $this->seConnecterAvecMotDePasse('admin@example.test', ['ROLE_ADMIN']);

        $this->client->request('GET', '/compte/supprimer');
        self::assertResponseRedirects('/compte');

        $this->client->request('POST', '/compte/supprimer', [
            '_token' => $this->jetonCsrfDeLaSession('compte-supprimer'),
            'account_deletion_form' => ['currentPassword' => self::MOT_DE_PASSE, 'confirm' => '1'],
        ]);
        self::assertResponseRedirects('/compte', null, 'Même avec un jeton valide et le bon mot de passe.');

        $relu = $this->relireUtilisateur($admin);
        self::assertFalse($relu->isAnonymized(), 'Le compte administrateur est intact.');
        self::assertSame('admin@example.test', $relu->getEmail());
    }

    public function testPostSansJetonCsrfDonne403(): void
    {
        $user = $this->seConnecterAvecMotDePasse('client@example.test');

        $this->client->request('POST', '/compte/supprimer', ['account_deletion_form' => ['currentPassword' => self::MOT_DE_PASSE, 'confirm' => '1']]);

        self::assertResponseStatusCodeSame(403);
        self::assertFalse($this->relireUtilisateur($user)->isAnonymized());
    }
}
