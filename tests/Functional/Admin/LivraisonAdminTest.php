<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Controller\Admin\ShippingZoneCountryCrudController;
use App\Controller\Admin\ShippingZoneCrudController;
use App\Entity\ShippingRate;
use App\Entity\ShippingZone;
use App\Entity\ShippingZoneCountry;
use App\Factory\AddressFactory;
use App\Factory\ProductFactory;
use App\Factory\ShippingRateFactory;
use App\Factory\ShippingZoneCountryFactory;
use App\Factory\ShippingZoneFactory;
use App\Shipping\ShippingCostCalculator;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;

final class LivraisonAdminTest extends AdminWebTestCase
{
    private const ZONE = 'ShippingZone';
    private const PAYS = 'ShippingZoneCountry';

    private function compter(string $table): int
    {
        return (int) self::getContainer()->get(EntityManagerInterface::class)->getConnection()->fetchOne('SELECT COUNT(*) FROM '.$table);
    }

    private function zoneNommee(string $nom): ?ShippingZone
    {
        return $this->em()->getRepository(ShippingZone::class)->findOneBy(['name' => $nom]);
    }

    /**
     * @param array<string, mixed> $modifications
     */
    private function creerZone(array $modifications): void
    {
        $this->connecterAdmin();
        $crawler = $this->client->request('GET', $this->urlAdmin('admin_zones_livraison_new'));
        $this->soumettre($this->formulaire($crawler), self::ZONE, $modifications + ['name' => 'Europe', 'position' => '1']);
    }

    /**
     * @return array<int, array<string, string>>
     */
    private function tarifsDeLaZone(ShippingZone $zone): array
    {
        $tarifs = [];
        foreach ($zone->getRates() as $i => $rate) {
            $tarifs[$i] = [
                'minItemsTotalExclVatInCents' => (string) $rate->getMinItemsTotalExclVatInCents(),
                'priceExclVatInCents' => (string) $rate->getPriceExclVatInCents(),
            ];
        }

        return $tarifs;
    }

    private function supprimer(string $route, string $id, string $controleur): void
    {
        $this->client->request('GET', $this->urlAdmin('admin'));
        $jeton = $this->jetonCsrfDeLaSession('ea-delete-'.$controleur);
        $this->client->request('POST', $this->urlAdmin($route, ['entityId' => $id]), ['token' => $jeton]);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function pagesAdmin(): iterable
    {
        yield 'zones' => ['admin_zones_livraison_index'];
        yield 'pays' => ['admin_pays_livres_index'];
    }

    #[DataProvider('pagesAdmin')]
    public function testAnonymeEtClientSimpleSontRefuses(string $route): void
    {
        $this->client->request('GET', $this->urlAdmin($route));
        self::assertResponseRedirects(null, null, 'Un anonyme doit être redirigé vers la connexion.');

        $this->connecter();
        $this->client->request('GET', $this->urlAdmin($route));
        self::assertResponseStatusCodeSame(403, 'Un client simple doit recevoir une 403.');
    }

    #[DataProvider('pagesAdmin')]
    public function testAdminVoitLesPages(string $route): void
    {
        $zone = ShippingZoneFactory::createOne(['name' => 'Benelux']);
        ShippingRateFactory::createOne(['zone' => $zone, 'minItemsTotalExclVatInCents' => 0, 'priceExclVatInCents' => 690]);
        ShippingZoneCountryFactory::createOne(['zone' => $zone, 'countryCode' => 'BE']);
        $this->connecterAdmin();
        $this->client->request('GET', $this->urlAdmin($route));

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Benelux');
    }

    public function testIndexDesZonesAfficheLesTarifsTries(): void
    {
        $zone = ShippingZoneFactory::createOne(['name' => 'Benelux']);
        ShippingRateFactory::createOne(['zone' => $zone, 'minItemsTotalExclVatInCents' => 10000, 'priceExclVatInCents' => 0]);
        ShippingRateFactory::createOne(['zone' => $zone, 'minItemsTotalExclVatInCents' => 0, 'priceExclVatInCents' => 690]);
        $this->connecterAdmin();
        $this->client->request('GET', $this->urlAdmin('admin_zones_livraison_index'));

        self::assertSelectorTextContains('body', "dès 0,00\u{A0}€ HT : 6,90\u{A0}€ HT ; dès 100,00\u{A0}€ HT : 0,00\u{A0}€ HT");
    }

    public function testCreationDUneZoneAvecDeuxTarifsEnCentimes(): void
    {
        $this->creerZone(['rates' => [
            ['minItemsTotalExclVatInCents' => '0', 'priceExclVatInCents' => '6,90'],
            ['minItemsTotalExclVatInCents' => '100', 'priceExclVatInCents' => '0'],
        ]]);

        self::assertResponseRedirects(null, null, 'La création valide doit rediriger.');
        $zone = $this->zoneNommee('Europe');
        self::assertNotNull($zone);
        $tarifs = $this->tarifsDeLaZone($zone);
        self::assertSame(
            [
                ['0', '690'],
                ['10000', '0'],
            ],
            array_map(static fn (array $t): array => array_values($t), array_values($tarifs)),
            'Les montants saisis en euros doivent être stockés en centimes.',
        );
    }

    public function testZoneSansTarifAuSeuilZeroRefusee(): void
    {
        $this->creerZone(['rates' => [['minItemsTotalExclVatInCents' => '50', 'priceExclVatInCents' => '5']]]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Un tarif au seuil 0 est obligatoire.');
        self::assertSame(0, $this->compter('shipping_zone'), 'Aucune zone ne doit être écrite.');
        self::assertSame(0, $this->compter('shipping_rate'), 'Aucun tarif ne doit être écrit.');
    }

    public function testDeuxTarifsAuMemeSeuilRefuses(): void
    {
        $this->creerZone(['rates' => [
            ['minItemsTotalExclVatInCents' => '0', 'priceExclVatInCents' => '5'],
            ['minItemsTotalExclVatInCents' => '0', 'priceExclVatInCents' => '3'],
        ]]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Deux tarifs ne peuvent pas avoir le même seuil.');
        self::assertSame(0, $this->compter('shipping_zone'));
    }

    public function testZoneSansAucunTarifRefusee(): void
    {
        $this->creerZone([]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, $this->compter('shipping_zone'), 'Une zone sans tarif ne doit pas être écrite.');
    }

    public function testMontantInvalideRefuse(): void
    {
        $this->creerZone(['rates' => [['minItemsTotalExclVatInCents' => '0', 'priceExclVatInCents' => '6,999']]]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, $this->compter('shipping_zone'));
    }

    public function testRetraitDUnTarifParLaCollectionSupprimeLaLigne(): void
    {
        $zone = ShippingZoneFactory::createOne(['name' => 'Europe']);
        ShippingRateFactory::createOne(['zone' => $zone, 'minItemsTotalExclVatInCents' => 0, 'priceExclVatInCents' => 690]);
        ShippingRateFactory::createOne(['zone' => $zone, 'minItemsTotalExclVatInCents' => 10000, 'priceExclVatInCents' => 0]);
        $this->connecterAdmin();
        $crawler = $this->client->request('GET', $this->urlAdmin('admin_zones_livraison_edit', ['entityId' => $zone->getId()]));
        $this->soumettre($this->formulaire($crawler), self::ZONE, ['rates' => [
            '0' => ['minItemsTotalExclVatInCents' => '0', 'priceExclVatInCents' => '6,90'],
        ]]);

        self::assertResponseRedirects();
        self::assertSame(1, $this->compter('shipping_rate'), 'Le tarif retiré doit être supprimé (orphanRemoval).');
    }

    public function testRetraitDuDernierTarifRefuse(): void
    {
        $zone = ShippingZoneFactory::createOne(['name' => 'Europe']);
        ShippingRateFactory::createOne(['zone' => $zone, 'minItemsTotalExclVatInCents' => 0, 'priceExclVatInCents' => 690]);
        $this->connecterAdmin();
        $crawler = $this->client->request('GET', $this->urlAdmin('admin_zones_livraison_edit', ['entityId' => $zone->getId()]));
        $this->soumettre($this->formulaire($crawler), self::ZONE, ['rates' => []]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(1, $this->compter('shipping_rate'), 'Le dernier tarif doit rester en base.');
    }

    public function testModificationDUnPrixEcritLesCentimes(): void
    {
        $zone = ShippingZoneFactory::createOne(['name' => 'Europe']);
        ShippingRateFactory::createOne(['zone' => $zone, 'minItemsTotalExclVatInCents' => 0, 'priceExclVatInCents' => 690]);
        $this->connecterAdmin();
        $crawler = $this->client->request('GET', $this->urlAdmin('admin_zones_livraison_edit', ['entityId' => $zone->getId()]));
        $this->soumettre($this->formulaire($crawler), self::ZONE, ['rates' => [
            '0' => ['minItemsTotalExclVatInCents' => '0', 'priceExclVatInCents' => '7,50'],
        ]]);

        self::assertResponseRedirects();
        $tarif = $this->zoneNommee('Europe')?->getRates()->first();
        self::assertInstanceOf(ShippingRate::class, $tarif);
        self::assertSame(750, $tarif->getPriceExclVatInCents());
    }

    public function testCreationDUnPaysPuisDoublonRefuse(): void
    {
        $zone = ShippingZoneFactory::createOne(['name' => 'Europe']);
        $this->connecterAdmin();

        $crawler = $this->client->request('GET', $this->urlAdmin('admin_pays_livres_new'));
        $this->soumettre($this->formulaire($crawler), self::PAYS, ['countryCode' => 'FR', 'zone' => (string) $zone->getId()]);
        self::assertResponseRedirects(null, null, 'La création valide doit rediriger.');
        self::assertSame(1, $this->compter('shipping_zone_country'));

        $crawler = $this->client->request('GET', $this->urlAdmin('admin_pays_livres_new'));
        $this->soumettre($this->formulaire($crawler), self::PAYS, ['countryCode' => 'FR', 'zone' => (string) $zone->getId()]);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Ce pays appartient déjà à une zone.');
        self::assertSame(1, $this->compter('shipping_zone_country'));
    }

    public function testFormulaireDEditionDuPaysSansCodePays(): void
    {
        ShippingZoneCountryFactory::createOne(['countryCode' => 'FR']);
        $this->connecterAdmin();
        $crawler = $this->client->request('GET', $this->urlAdmin('admin_pays_livres_edit', ['entityId' => 'FR']));

        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('[name="ShippingZoneCountry[countryCode]"]'), 'Le code pays ne doit pas être modifiable.');
        self::assertCount(1, $crawler->filter('[name="ShippingZoneCountry[zone]"]'), 'La zone doit être modifiable.');
    }

    public function testDeplacementDUnPaysVersUneAutreZone(): void
    {
        $ancienne = ShippingZoneFactory::createOne(['name' => 'Ancienne']);
        ShippingRateFactory::createOne(['zone' => $ancienne, 'priceExclVatInCents' => 990]);
        $nouvelle = ShippingZoneFactory::createOne(['name' => 'Nouvelle']);
        ShippingRateFactory::createOne(['zone' => $nouvelle, 'priceExclVatInCents' => 450]);
        ShippingZoneCountryFactory::createOne(['countryCode' => 'FR', 'zone' => $ancienne]);
        $this->connecterAdmin();
        $crawler = $this->client->request('GET', $this->urlAdmin('admin_pays_livres_edit', ['entityId' => 'FR']));
        $this->soumettre($this->formulaire($crawler), self::PAYS, ['zone' => (string) $nouvelle->getId()]);

        self::assertResponseRedirects();
        $pays = $this->em()->find(ShippingZoneCountry::class, 'FR');
        self::assertSame($nouvelle->getId(), $pays?->getZone()?->getId(), 'Le pays doit être dans la nouvelle zone.');
        self::assertSame(450, self::getContainer()->get(ShippingCostCalculator::class)->priceExclVatFor('FR', 0));
    }

    public function testCodePaysForgeALEditionIgnore(): void
    {
        ShippingZoneCountryFactory::createOne(['countryCode' => 'FR']);
        $this->connecterAdmin();
        $crawler = $this->client->request('GET', $this->urlAdmin('admin_pays_livres_edit', ['entityId' => 'FR']));
        $this->soumettre($this->formulaire($crawler), self::PAYS, ['countryCode' => 'DE']);

        self::assertResponseRedirects();
        self::assertNotNull($this->em()->find(ShippingZoneCountry::class, 'FR'), 'Le code d\'origine doit rester.');
        self::assertNull($this->em()->find(ShippingZoneCountry::class, 'DE'), 'Le code forgé doit être ignoré.');
    }

    public function testSuppressionDUnPaysLibre(): void
    {
        ShippingZoneCountryFactory::createOne(['countryCode' => 'FR']);
        $this->connecterAdmin();
        $this->supprimer('admin_pays_livres_delete', 'FR', ShippingZoneCountryCrudController::class);

        self::assertResponseRedirects();
        self::assertNull($this->em()->find(ShippingZoneCountry::class, 'FR'));
    }

    public function testZoneAvecPaysNonSupprimee(): void
    {
        $zone = ShippingZoneFactory::createOne(['name' => 'Europe']);
        ShippingRateFactory::createOne(['zone' => $zone]);
        ShippingZoneCountryFactory::createOne(['zone' => $zone, 'countryCode' => 'FR']);
        $this->connecterAdmin();
        $this->supprimer('admin_zones_livraison_delete', (string) $zone->getId(), ShippingZoneCrudController::class);

        self::assertResponseStatusCodeSame(303);
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'Cette zone compte 1 pays');
        self::assertNotNull($this->zoneNommee('Europe'));
        self::assertSame(1, $this->compter('shipping_rate'));
    }

    public function testZoneSansPaysSupprimeeAvecSesTarifs(): void
    {
        $zone = ShippingZoneFactory::createOne(['name' => 'Europe']);
        ShippingRateFactory::createOne(['zone' => $zone]);
        $this->connecterAdmin();
        $this->supprimer('admin_zones_livraison_delete', (string) $zone->getId(), ShippingZoneCrudController::class);

        self::assertResponseRedirects();
        self::assertNull($this->zoneNommee('Europe'));
        self::assertSame(0, $this->compter('shipping_rate'), 'Les tarifs doivent partir avec la zone.');
    }

    public function testActionsEnMasseAbsentesDesIndex(): void
    {
        ShippingZoneFactory::createOne();
        ShippingZoneCountryFactory::createOne();
        $this->connecterAdmin();

        foreach (['admin_zones_livraison_index', 'admin_pays_livres_index'] as $route) {
            $crawler = $this->client->request('GET', $this->urlAdmin($route));
            self::assertCount(0, $crawler->filter('.batch-actions, [data-action-name="batch-delete"], .action-batchDelete'), $route.' : pas de suppression en masse.');
        }
    }

    public function testUnTarifModifieEnCoursDeCommandeRamenePuisAuRecapitulatif(): void
    {
        $this->assurerZoneDePort(['BE'], 990);
        $user = $this->connecterAdmin();
        $adresse = AddressFactory::createOne(['user' => $user]);
        ProductFactory::createOne(['slug' => 'violon-test', 'priceExclVatInCents' => 1000, 'vatRateBasisPoints' => 2100, 'stock' => 5]);
        $this->ajouterAuPanier('violon-test', 2);

        $crawler = $this->client->request('GET', '/commande/recapitulatif', ['shipping' => $adresse->getId()->toRfc4122()]);
        self::assertSelectorTextContains('.cart-totals', '36,18');
        $confirmation = $crawler->selectButton('Confirmer la commande')->form();

        $zone = $this->em()->getRepository(ShippingZoneCountry::class)->find('BE')?->getZone();
        self::assertNotNull($zone);
        $crawler = $this->client->request('GET', $this->urlAdmin('admin_zones_livraison_edit', ['entityId' => $zone->getId()]));
        $this->soumettre($this->formulaire($crawler), self::ZONE, ['rates' => [
            '0' => ['minItemsTotalExclVatInCents' => '0', 'priceExclVatInCents' => '20'],
        ]]);
        self::assertResponseRedirects();

        $this->client->submit($confirmation);

        self::assertResponseRedirects();
        self::assertStringContainsString('/commande/recapitulatif?', (string) $this->client->getResponse()->headers->get('Location'));
        self::assertSame(0, $this->nombreDeCommandes(), 'Aucune commande ne doit être créée au prix de port périmé.');
    }
}
