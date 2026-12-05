<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security;

use App\Entity\Address;
use App\Entity\User;
use App\Security\Voter\AddressVoter;
use App\Security\Voter\OrderVoter;
use App\Tests\Support\Construction;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

/**
 * OrderVoter et AddressVoter avec des jetons simulés (aucune base).
 */
final class VotersTest extends TestCase
{
    private function jeton(User $user): TokenInterface
    {
        return new UsernamePasswordToken($user, 'main', $user->getRoles());
    }

    private function admin(): User
    {
        return Construction::user('admin@exemple.org')->setRoles(['ROLE_ADMIN']);
    }

    private function voterCommande(): OrderVoter
    {
        // Gestionnaire de décision minimal : ROLE_ADMIN accordé si le jeton porte ce rôle.
        $gestionnaire = $this->createStub(AccessDecisionManagerInterface::class);
        $gestionnaire->method('decide')->willReturnCallback(
            static fn (TokenInterface $jeton, array $attributs): bool => \in_array('ROLE_ADMIN', $attributs, true) && \in_array('ROLE_ADMIN', $jeton->getRoleNames(), true),
        );

        return new OrderVoter($gestionnaire);
    }

    private function adresse(User $proprietaire): Address
    {
        return new Address($proprietaire);
    }

    public function testLeProprietaireVoitEtAnnuleSaCommande(): void
    {
        $client = Construction::user();
        $commande = Construction::order($client);
        $voter = $this->voterCommande();

        self::assertSame(VoterInterface::ACCESS_GRANTED, $voter->vote($this->jeton($client), $commande, [OrderVoter::VIEW]));
        self::assertSame(VoterInterface::ACCESS_GRANTED, $voter->vote($this->jeton($client), $commande, [OrderVoter::CANCEL]), 'Le statut est vérifié par le service, pas par le voter.');
    }

    public function testUnAutreClientEstRefuse(): void
    {
        $commande = Construction::order(Construction::user('a@exemple.org'));
        $autre = Construction::user('b@exemple.org');
        $voter = $this->voterCommande();

        self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote($this->jeton($autre), $commande, [OrderVoter::VIEW]));
        self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote($this->jeton($autre), $commande, [OrderVoter::CANCEL]));
    }

    public function testUnAdminVoitMaisNAnnulePasLaCommandeDUnClient(): void
    {
        $commande = Construction::order(Construction::user('client@exemple.org'));
        $voter = $this->voterCommande();
        $jeton = $this->jeton($this->admin());

        self::assertSame(VoterInterface::ACCESS_GRANTED, $voter->vote($jeton, $commande, [OrderVoter::VIEW]), 'Un admin peut consulter.');
        self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote($jeton, $commande, [OrderVoter::CANCEL]), 'Annuler est réservé au propriétaire.');
    }

    public function testUnAnonymeEstRefuse(): void
    {
        $commande = Construction::order();
        $voter = $this->voterCommande();

        self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote(new NullToken(), $commande, [OrderVoter::VIEW]));
        self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote(new NullToken(), $commande, [OrderVoter::CANCEL]));
    }

    public function testSujetDUnAutreTypeOuAttributInconnuProvoqueUneAbstention(): void
    {
        $client = Construction::user();
        $voter = $this->voterCommande();

        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $voter->vote($this->jeton($client), new \stdClass(), [OrderVoter::VIEW]));
        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $voter->vote($this->jeton($client), Construction::order($client), ['AUTRE']));
    }

    public function testLeProprietaireGereSonAdresse(): void
    {
        $client = Construction::user();

        self::assertSame(VoterInterface::ACCESS_GRANTED, (new AddressVoter())->vote($this->jeton($client), $this->adresse($client), [AddressVoter::MANAGE]));
    }

    public function testUnAutreClientNeGerePasLAdresse(): void
    {
        $adresse = $this->adresse(Construction::user('a@exemple.org'));

        self::assertSame(VoterInterface::ACCESS_DENIED, (new AddressVoter())->vote($this->jeton(Construction::user('b@exemple.org')), $adresse, [AddressVoter::MANAGE]));
    }

    public function testUnAdminNeGerePasLAdresseDUnClient(): void
    {
        $adresse = $this->adresse(Construction::user('client@exemple.org'));

        self::assertSame(VoterInterface::ACCESS_DENIED, (new AddressVoter())->vote($this->jeton($this->admin()), $adresse, [AddressVoter::MANAGE]));
    }

    public function testUnAnonymeNeGerePasLAdresse(): void
    {
        $adresse = $this->adresse(Construction::user());

        self::assertSame(VoterInterface::ACCESS_DENIED, (new AddressVoter())->vote(new NullToken(), $adresse, [AddressVoter::MANAGE]));
    }

    public function testAdresseVoterSAbstientPourUnAutreSujet(): void
    {
        self::assertSame(VoterInterface::ACCESS_ABSTAIN, (new AddressVoter())->vote($this->jeton(Construction::user()), new \stdClass(), [AddressVoter::MANAGE]));
    }
}
