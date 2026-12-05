<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\InstrumentFamily;
use App\Entity\Menu;
use App\Entity\MenuItem;
use App\Entity\Product;
use App\Entity\ShippingRate;
use App\Entity\ShippingZone;
use App\Entity\User;
use App\Story\DemoStory;
use App\Tests\Support\IntegrationTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Invariants de la story de démo (partagée avec `doctrine:fixtures:load -n`).
 */
final class DemoStoryTest extends IntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        DemoStory::load();
    }

    public function testChaqueFamillePublieeADesInstrumentsPublies(): void
    {
        $familles = $this->em()->getRepository(InstrumentFamily::class)->findBy(['isPublished' => true]);

        self::assertGreaterThanOrEqual(5, count($familles), 'Au moins cinq familles publiées sont attendues.');
        foreach ($familles as $famille) {
            $publies = $famille->getInstruments()->filter(static fn ($i) => $i->isPublished());
            self::assertGreaterThanOrEqual(3, count($publies), sprintf('La famille « %s » doit avoir plusieurs instruments publiés.', $famille->getName()));
        }
    }

    public function testLeCatalogueContientDuNonPublie(): void
    {
        self::assertNotEmpty($this->em()->getRepository(InstrumentFamily::class)->findBy(['isPublished' => false]), 'Une famille non publiée est attendue.');
        self::assertNotNull($this->em()->getRepository(\App\Entity\Instrument::class)->findOneBy(['isPublished' => false]), 'Un instrument non publié est attendu.');
    }

    public function testLeMenuPrincipalExisteEtCibleLesFamilles(): void
    {
        $principal = $this->em()->find(Menu::class, 'principal');

        self::assertNotNull($principal, 'Le menu principal (slug « principal ») doit exister.');
        $types = array_map(static fn (MenuItem $i) => $i->getTargetType(), $principal->getItems()->toArray());
        self::assertContains('family', $types, 'Le menu principal doit pointer vers des familles.');
        self::assertContains('url', $types, 'Le menu principal doit contenir une URL libre.');
    }

    public function testChaqueFamillePublieeAUnMenuRattache(): void
    {
        foreach ($this->em()->getRepository(InstrumentFamily::class)->findBy(['isPublished' => true]) as $famille) {
            $menus = $this->em()->getRepository(Menu::class)->findBy(['family' => $famille]);
            self::assertNotEmpty($menus, sprintf('La famille publiée « %s » doit avoir un menu.', $famille->getName()));
        }
    }

    public function testUnMenuPointeVersUnContenuNonPublie(): void
    {
        $cible = $this->em()->createQuery(
            'SELECT COUNT(i) FROM App\Entity\MenuItem i LEFT JOIN i.targetInstrument ti LEFT JOIN i.targetFamily tf WHERE ti.isPublished = false OR tf.isPublished = false',
        )->getSingleScalarResult();

        self::assertGreaterThan(0, (int) $cible, 'Au moins une entrée de menu doit viser un contenu non publié.');
    }

    public function testLesProduitsSontRealistesEnCentimes(): void
    {
        $produits = $this->em()->getRepository(Product::class)->findAll();

        self::assertGreaterThanOrEqual(12, count($produits), 'Une douzaine de produits au moins est attendue.');
        self::assertContains(0, array_map(static fn (Product $p) => $p->getStock(), $produits), 'Un produit doit être en rupture de stock.');
        self::assertContains(2100, array_map(static fn (Product $p) => $p->getVatRateBasisPoints(), $produits), 'Le taux de 21 % est attendu.');
        self::assertGreaterThan(1, count(array_unique(array_map(static fn (Product $p) => $p->getVatRateBasisPoints(), $produits))), 'Plusieurs taux de TVA sont attendus.');
        foreach ($produits as $produit) {
            self::assertNotNull($produit->getInstrument(), sprintf('Le produit « %s » doit être lié à un instrument.', $produit->getName()));
            self::assertFileExists(dirname(__DIR__, 2).'/public/uploads/products/'.$produit->getImageFilename(), 'L\'image du produit doit avoir été copiée.');
        }
    }

    public function testLesComptesDeDemoOntDesMotsDePasseHaches(): void
    {
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);
        $admin = $this->em()->getRepository(User::class)->findOneBy(['email' => 'admin@example.test']);
        $client = $this->em()->getRepository(User::class)->findOneBy(['email' => 'client@example.test']);

        self::assertNotNull($admin);
        self::assertContains('ROLE_ADMIN', $admin->getRoles(), 'L\'administrateur doit avoir ROLE_ADMIN.');
        self::assertTrue($hasher->isPasswordValid($admin, DemoStory::MOT_DE_PASSE_ADMIN), 'Le mot de passe admin doit être haché et valide.');
        self::assertNotNull($client);
        self::assertNotContains('ROLE_ADMIN', $client->getRoles());
        self::assertTrue($hasher->isPasswordValid($client, DemoStory::MOT_DE_PASSE_CLIENT), 'Le mot de passe client doit être haché et valide.');
        self::assertCount(2, $client->getAddresses(), 'Le client de démo a deux adresses (BE et FR).');
    }

    public function testLesZonesDePortCouvrentLaBelgiqueEtOffrentLePortAuDessusDUnSeuil(): void
    {
        $zones = $this->em()->getRepository(ShippingZone::class)->findAll();

        self::assertGreaterThanOrEqual(3, count($zones), 'Au moins trois zones de port sont attendues.');
        $codes = [];
        foreach ($zones as $zone) {
            foreach ($zone->getCountries() as $pays) {
                $codes[] = $pays->getCountryCode();
            }
            $prix = array_map(static fn (ShippingRate $r) => $r->getPriceExclVatInCents(), $zone->getRates()->toArray());
            self::assertContains(0, $prix, sprintf('La zone « %s » doit offrir le port au-dessus d\'un seuil.', $zone->getName()));
        }
        self::assertContains('BE', $codes);
        self::assertContains('FR', $codes);
    }
}
