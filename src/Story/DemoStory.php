<?php

declare(strict_types=1);

namespace App\Story;

use App\Factory\AddressFactory;
use App\Factory\InstrumentFactory;
use App\Factory\InstrumentFamilyFactory;
use App\Factory\MenuFactory;
use App\Factory\MenuItemFactory;
use App\Factory\ProductFactory;
use App\Factory\ShippingRateFactory;
use App\Factory\ShippingZoneCountryFactory;
use App\Factory\ShippingZoneFactory;
use App\Factory\UserFactory;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Zenstruck\Foundry\Attribute\AsFixture;
use Zenstruck\Foundry\Story;

/**
 * Données de démo (`doctrine:fixtures:load -n`) : familles, instruments, menus, produits, utilisateurs, zones de port.
 * Pas de commandes tant que le workflow `order_process` n'est pas configuré.
 *
 * Comptes de démo (mot de passe de dev uniquement) :
 *  - admin@example.test / admin-demo-2026 (ROLE_ADMIN)
 *  - client@example.test / client-demo-2026
 */
#[AsFixture(name: 'main')]
final class DemoStory extends Story
{
    public const string MOT_DE_PASSE_ADMIN = 'admin-demo-2026';
    public const string MOT_DE_PASSE_CLIENT = 'client-demo-2026';

    public function __construct(
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
        private readonly Filesystem $filesystem,
    ) {
    }

    public function build(): void
    {
        $this->creerCatalogue();
        $this->creerMenus();
        $this->creerProduits();
        $this->creerUtilisateurs();
        $this->creerZonesDePort();
    }

    private function creerCatalogue(): void
    {
        foreach (DemoCatalogue::families() as $i => $famille) {
            $objetFamille = InstrumentFamilyFactory::createOne([
                'slug' => $famille['slug'],
                'name' => $famille['name'],
                'presentation' => $famille['presentation'],
                'imageFilename' => $this->copierImage('families', $famille['slug']),
                'position' => ($i + 1) * 10,
                'isPublished' => $famille['published'],
            ]);

            foreach ($famille['instruments'] as $j => $instrument) {
                InstrumentFactory::createOne([
                    'slug' => $instrument['slug'],
                    'name' => $instrument['name'],
                    'family' => $objetFamille,
                    'presentation' => $instrument['presentation'],
                    'history' => $instrument['history'],
                    'imageFilename' => $this->copierImage('instruments', $instrument['slug']),
                    'position' => ($j + 1) * 10,
                    'isPublished' => $instrument['published'],
                ]);
            }
        }
    }

    private function creerMenus(): void
    {
        $principal = MenuFactory::createOne(['slug' => 'principal', 'name' => 'Menu principal', 'position' => 0]);
        $position = 10;
        foreach (DemoCatalogue::families() as $famille) {
            // La famille non publiée garde son entrée : le composant de menu doit la masquer.
            MenuItemFactory::createOne([
                'menu' => $principal,
                'label' => $famille['name'],
                'url' => null,
                'targetFamily' => InstrumentFamilyFactory::find(['slug' => $famille['slug']]),
                'position' => $position,
            ]);
            $position += 10;
        }
        MenuItemFactory::createOne([
            'menu' => $principal,
            'label' => 'Histoire des instruments (Wikipédia)',
            'url' => 'https://fr.wikipedia.org/wiki/Instrument_de_musique',
            'position' => $position,
        ]);

        $positionMenu = 10;
        foreach (DemoCatalogue::families() as $famille) {
            if (!$famille['published']) {
                continue;
            }
            $menu = MenuFactory::createOne([
                'slug' => 'menu-'.$famille['slug'],
                'name' => 'Menu '.$famille['name'],
                'family' => InstrumentFamilyFactory::find(['slug' => $famille['slug']]),
                'position' => $positionMenu,
            ]);
            $positionMenu += 10;

            foreach ($famille['instruments'] as $k => $instrument) {
                // Les instruments non publiés restent dans le menu : à masquer à l'affichage.
                MenuItemFactory::createOne([
                    'menu' => $menu,
                    'label' => $instrument['name'],
                    'url' => null,
                    'targetInstrument' => InstrumentFactory::find(['slug' => $instrument['slug']]),
                    'position' => ($k + 1) * 10,
                ]);
            }
        }
    }

    private function creerProduits(): void
    {
        foreach (DemoCatalogue::products() as $produit) {
            ProductFactory::createOne([
                'slug' => $produit['slug'],
                'instrument' => InstrumentFactory::find(['slug' => $produit['instrument']]),
                'name' => $produit['name'],
                'description' => $produit['description'],
                'priceExclVatInCents' => $produit['price'],
                'vatRateBasisPoints' => $produit['vat'],
                'stock' => $produit['stock'],
                'imageFilename' => $this->copierImage('products', $produit['slug']),
                'isPublished' => $produit['published'],
            ]);
        }
    }

    private function creerUtilisateurs(): void
    {
        UserFactory::new()->avecMotDePasse(self::MOT_DE_PASSE_ADMIN)->create([
            'email' => 'admin@example.test',
            'roles' => ['ROLE_ADMIN'],
            'firstName' => 'Alice',
            'lastName' => 'Administratrice',
        ]);

        $client = UserFactory::new()->avecMotDePasse(self::MOT_DE_PASSE_CLIENT)->create([
            'email' => 'client@example.test',
            'firstName' => 'Camille',
            'lastName' => 'Dupont',
        ]);
        AddressFactory::createOne([
            'user' => $client,
            'label' => 'Domicile',
            'firstName' => 'Camille',
            'lastName' => 'Dupont',
            'line1' => '12 rue de la Musique',
            'postalCode' => '1000',
            'city' => 'Bruxelles',
            'countryCode' => 'BE',
            'phone' => '+32 2 123 45 67',
        ]);
    }

    /**
     * Paliers : [seuil de sous-total HT, prix de port HT] en centimes ; le seuil le plus élevé offre le port.
     */
    private function creerZonesDePort(): void
    {
        $zones = [
            ['Benelux', 10, ['BE', 'LU', 'NL'], [[0, 990], [20000, 490], [50000, 0]]],
            ['France', 20, ['FR'], [[0, 1290], [30000, 690], [60000, 0]]],
            ['Reste de l\'Union européenne', 30, ['DE', 'IT', 'ES', 'PT', 'AT', 'IE'], [[0, 1990], [40000, 1290], [100000, 0]]],
        ];

        foreach ($zones as [$nom, $position, $pays, $paliers]) {
            $zone = ShippingZoneFactory::createOne(['name' => $nom, 'position' => $position]);
            foreach ($pays as $code) {
                ShippingZoneCountryFactory::createOne(['zone' => $zone, 'countryCode' => $code]);
            }
            foreach ($paliers as [$seuil, $prix]) {
                ShippingRateFactory::createOne([
                    'zone' => $zone,
                    'minItemsTotalExclVatInCents' => $seuil,
                    'priceExclVatInCents' => $prix,
                ]);
            }
        }
    }

    /**
     * Copie l'image versionnée (fixtures/images/<dossier>/<slug>.png) dans public/uploads/<dossier>/ et renvoie
     * le nom de fichier à stocker en base (comme le ferait Vich).
     */
    private function copierImage(string $dossier, string $slug): string
    {
        $nom = $slug.'.png';
        $this->filesystem->copy(
            $this->projectDir.'/fixtures/images/'.$dossier.'/'.$nom,
            $this->projectDir.'/public/uploads/'.$dossier.'/'.$nom,
            true,
        );

        return $nom;
    }
}
