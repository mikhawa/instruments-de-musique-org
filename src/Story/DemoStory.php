<?php

declare(strict_types=1);

namespace App\Story;

use App\Admin\AdminOrderTransitioner;
use App\Admin\AdminTransitionResult;
use App\Cart\CartLine;
use App\Entity\Address;
use App\Entity\Product;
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
use App\Order\OrderBuilder;
use App\Order\OrderTransition;
use App\Order\OrderWorkflow;
use App\Payment\Fake\FakePaymentGateway;
use App\Payment\Fake\FakePaymentScenario;
use App\Payment\PaymentOutcome;
use App\Payment\PaymentResultHandler;
use App\Shipping\Carrier;
use App\Shipping\ShipmentDetails;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Zenstruck\Foundry\Attribute\AsFixture;
use Zenstruck\Foundry\Story;

/**
 * Données de démo (`doctrine:fixtures:load -n`) : familles, instruments, menus, produits, utilisateurs, zones de port.
 * Commandes `pending_payment`, `cancelled`, `paid` et `shipped` créées par le chemin réel (OrderBuilder + OrderWorkflow) ;
 * les commandes payées passent par PaymentResultHandler avec la passerelle factice, donc le stock est décrémenté
 * et trois emails sont mis en file à chaque chargement (transport `async`, à consommer par le worker) : deux confirmations de paiement et un avis d'expédition.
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
        private readonly OrderBuilder $orderBuilder,
        private readonly OrderWorkflow $orderWorkflow,
        private readonly EntityManagerInterface $entityManager,
        private readonly PaymentResultHandler $paymentResultHandler,
        private readonly FakePaymentGateway $paymentGateway,
        private readonly AdminOrderTransitioner $adminOrderTransitioner,
    ) {
    }

    public function build(): void
    {
        $this->creerCatalogue();
        $this->creerMenus();
        $this->creerProduits();
        $this->creerUtilisateurs();
        $this->creerZonesDePort();
        $this->creerCommandes();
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
     * Commandes du client de démo, construites hors requête HTTP : les lignes sont fournies directement à OrderBuilder
     * (sans session), puis le statut change uniquement par le workflow.
     */
    private function creerCommandes(): void
    {
        $client = UserFactory::find(['email' => 'client@example.test']);

        $adresseBe = $this->entityManager->getRepository(Address::class)->findOneBy(['user' => $client, 'countryCode' => 'BE']);
        $adresseFr = AddressFactory::createOne([
            'user' => $client,
            'label' => 'Résidence secondaire',
            'firstName' => 'Camille',
            'lastName' => 'Dupont',
            'line1' => '5 avenue des Arts',
            'postalCode' => '75002',
            'city' => 'Paris',
            'countryCode' => 'FR',
        ]);
        \assert($adresseBe instanceof Address);

        $produit = static fn (string $slug): Product => ProductFactory::find(['slug' => $slug]);

        $enAttente = $this->orderBuilder->build($client, $adresseBe, $adresseBe, [
            new CartLine($produit('guitare-classique-cedre'), 1),
        ]);
        $this->entityManager->persist($enAttente);
        $this->orderWorkflow->transition($enAttente, OrderTransition::Checkout);

        $annulee = $this->orderBuilder->build($client, $adresseFr, $adresseBe, [
            new CartLine($produit('flute-traversiere-argentee'), 2),
        ]);
        $this->entityManager->persist($annulee);
        $this->orderWorkflow->transition($annulee, OrderTransition::Checkout);
        $this->orderWorkflow->transition($annulee, OrderTransition::Cancel);

        $payee = $this->orderBuilder->build($client, $adresseBe, $adresseBe, [
            new CartLine($produit('cajon-flamenco'), 1),
            new CartLine($produit('partition-suites-violoncelle-bach'), 2),
        ]);
        $this->entityManager->persist($payee);
        $this->orderWorkflow->transition($payee, OrderTransition::Checkout);
        $this->payer($payee);

        $expediee = $this->orderBuilder->build($client, $adresseFr, $adresseFr, [
            new CartLine($produit('trompette-si-bemol-etude'), 1),
        ]);
        $this->entityManager->persist($expediee);
        $this->orderWorkflow->transition($expediee, OrderTransition::Checkout);
        $this->payer($expediee);
        $expedition = $this->adminOrderTransitioner->ship($expediee, new ShipmentDetails(Carrier::Colissimo, 'DEMO0000000001FR'), null);
        if (AdminTransitionResult::Applied !== $expedition) {
            throw new \LogicException('L\'expédition de la commande de démo a échoué.');
        }
    }

    /**
     * Paiement par le chemin réel (succès simulé) : stock décrémenté et email mis en file par l'abonné à `pay`.
     */
    private function payer(\App\Entity\Order $commande): void
    {
        $traitement = $this->paymentResultHandler->handle(
            $this->paymentGateway->simulate($commande, FakePaymentScenario::Success),
        );

        if (PaymentOutcome::Paid !== $traitement->outcome) {
            throw new \LogicException(sprintf('Le paiement de la commande de démo a échoué (%s).', $traitement->outcome->name));
        }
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
