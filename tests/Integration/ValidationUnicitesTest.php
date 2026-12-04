<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\InstrumentFamily;
use App\Entity\Product;
use App\Entity\ShippingRate;
use App\Entity\ShippingZone;
use App\Entity\ShippingZoneCountry;
use App\Entity\User;
use App\Factory\InstrumentFamilyFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Tests\Support\IntegrationTestCase;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Contraintes nécessitant la base (UniqueEntity) et validation de ShippingZone.
 */
final class ValidationUnicitesTest extends IntegrationTestCase
{
    private function validateur(): ValidatorInterface
    {
        return self::getContainer()->get(ValidatorInterface::class);
    }

    private function tarif(int $seuil, int $prix): ShippingRate
    {
        return (new ShippingRate())->setMinItemsTotalExclVatInCents($seuil)->setPriceExclVatInCents($prix);
    }

    public function testSlugDeFamilleDuplique(): void
    {
        InstrumentFamilyFactory::createOne(['slug' => 'cordes']);
        $doublon = (new InstrumentFamily())->setSlug('cordes')->setName('Cordes bis');

        self::assertGreaterThan(0, \count($this->validateur()->validateProperty($doublon, 'slug')) + \count($this->validateur()->validate($doublon)), 'Un slug de famille dupliqué doit être refusé.');
    }

    public function testSlugDeProduitDuplique(): void
    {
        ProductFactory::createOne(['slug' => 'violon-ancien']);
        $doublon = (new Product())->setSlug('violon-ancien')->setName('Autre')->setPriceExclVatInCents(1000);

        $violations = $this->validateur()->validate($doublon);

        self::assertGreaterThan(0, \count($violations), 'Un slug de produit dupliqué doit être refusé (UniqueEntity).');
    }

    public function testEmailDUtilisateurDuplique(): void
    {
        UserFactory::createOne(['email' => 'jeanne@exemple.org']);
        $doublon = (new User())->setEmail('jeanne@exemple.org')->setPassword('x')->setFirstName('A')->setLastName('B');

        self::assertGreaterThan(0, \count($this->validateur()->validate($doublon)), 'Un email dupliqué doit être refusé.');
    }

    public function testZoneSansTarifAuSeuilZeroEstInvalide(): void
    {
        $zone = (new ShippingZone())->setName('Zone test')->addRate($this->tarif(10000, 0));

        self::assertGreaterThan(0, \count($this->validateur()->validate($zone)), 'Sans tarif au seuil 0 : invalide.');
    }

    public function testZoneSansAucunTarifEstInvalide(): void
    {
        self::assertGreaterThan(0, \count($this->validateur()->validate((new ShippingZone())->setName('Zone test'))), 'Au moins un tarif est exigé.');
    }

    public function testZoneAvecDeuxTarifsAuMemeSeuilEstInvalide(): void
    {
        $zone = (new ShippingZone())->setName('Zone test')->addRate($this->tarif(0, 500))->addRate($this->tarif(0, 700));

        self::assertGreaterThan(0, \count($this->validateur()->validate($zone)), 'Deux seuils identiques : invalide.');
    }

    public function testZoneAvecTarifAuSeuilZeroEstValide(): void
    {
        $zone = (new ShippingZone())->setName('Zone test')->addRate($this->tarif(0, 995))->addRate($this->tarif(15000, 0));

        self::assertCount(0, $this->validateur()->validate($zone), 'Un tarif au seuil 0 et un tarif gratuit plus haut : valide.');
    }

    public function testPaysDejaRattacheAUneAutreZoneEstInvalide(): void
    {
        $zoneA = (new ShippingZone())->setName('Belgique')->addRate($this->tarif(0, 995));
        $zoneA->addCountry((new ShippingZoneCountry())->setCountryCode('BE'));
        $this->em()->persist($zoneA);
        $this->em()->flush();

        $zoneB = (new ShippingZone())->setName('Autre zone')->addRate($this->tarif(0, 1500));
        $doublon = (new ShippingZoneCountry())->setCountryCode('BE');
        $zoneB->addCountry($doublon);

        self::assertGreaterThan(0, \count($this->validateur()->validate($doublon)), 'BE est déjà rattaché à une autre zone.');
    }

    public function testNomDeZoneDuplique(): void
    {
        $zone = (new ShippingZone())->setName('Belgique')->addRate($this->tarif(0, 995));
        $this->em()->persist($zone);
        $this->em()->flush();

        $doublon = (new ShippingZone())->setName('Belgique')->addRate($this->tarif(0, 500));

        self::assertGreaterThan(0, \count($this->validateur()->validate($doublon)), 'Le nom de zone doit être unique.');
    }
}
