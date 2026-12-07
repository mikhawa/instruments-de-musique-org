<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Controller\Admin\ProductCrudController;
use App\Entity\Product;
use App\Enum\OrderStatus;
use App\Factory\ProductFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class ProduitAdminTest extends AdminWebTestCase
{
    private const RACINE = 'Product';

    /** @var list<string> fichiers créés dans public/uploads/products par un test */
    private array $fichiersACreer = [];

    protected function tearDown(): void
    {
        foreach ($this->fichiersACreer as $chemin) {
            if (is_file($chemin)) {
                unlink($chemin);
            }
        }
        $this->fichiersACreer = [];

        parent::tearDown();
    }

    private function produit(string $slug): ?Product
    {
        return $this->em()->find(Product::class, $slug);
    }

    private function nombreDeProduits(): int
    {
        return (int) self::getContainer()->get(EntityManagerInterface::class)->getConnection()->fetchOne('SELECT COUNT(*) FROM product');
    }

    /**
     * @param array<string, mixed> $modifications
     */
    private function creer(array $modifications): void
    {
        $this->connecterAdmin();
        $crawler = $this->client->request('GET', $this->urlAdmin('admin_produits_new'));
        $this->soumettre($this->formulaire($crawler), self::RACINE, $modifications + [
            'slug' => 'violon-test',
            'name' => 'Violon test',
            'priceExclVatInCents' => '19,99',
            'vatRateBasisPoints' => '2100',
            'stock' => '5',
            'isPublished' => '1',
        ]);
    }

    private function supprimer(string $slug): void
    {
        $this->client->request('GET', $this->urlAdmin('admin'));
        $jeton = $this->jetonCsrfDeLaSession('ea-delete-'.ProductCrudController::class);
        $this->client->request('POST', $this->urlAdmin('admin_produits_delete', ['entityId' => $slug]), ['token' => $jeton]);
    }

    public function testCreationConvertitLePrixSaisiEnCentimes(): void
    {
        $this->creer(['vatRateBasisPoints' => '600', 'stock' => '7']);

        self::assertResponseRedirects(null, null, 'La création valide doit rediriger.');
        $produit = $this->produit('violon-test');
        self::assertNotNull($produit, 'Le produit doit exister en base.');
        self::assertSame(1999, $produit->getPriceExclVatInCents(), '« 19,99 » doit donner 1999 centimes.');
        self::assertSame(600, $produit->getVatRateBasisPoints(), 'La TVA choisie doit être enregistrée.');
        self::assertSame(7, $produit->getStock(), 'Le stock initial doit être enregistré.');
    }

    public function testPrixAvecTroisDecimalesRefuse(): void
    {
        $this->creer(['priceExclVatInCents' => '19,999']);

        self::assertResponseStatusCodeSame(422, 'Un prix à trois décimales doit être refusé.');
        self::assertSame(0, $this->nombreDeProduits(), 'Aucun produit ne doit être créé.');
    }

    public function testPrixNonNumeriqueRefuse(): void
    {
        $this->creer(['priceExclVatInCents' => 'abc']);

        self::assertResponseStatusCodeSame(422, 'Un prix non numérique doit être refusé.');
        self::assertSame(0, $this->nombreDeProduits(), 'Aucun produit ne doit être créé.');
    }

    public function testFormulaireDEditionSansChampStockNiSlug(): void
    {
        ProductFactory::createOne(['slug' => 'luth-test']);
        $this->connecterAdmin();
        $crawler = $this->client->request('GET', $this->urlAdmin('admin_produits_edit', ['entityId' => 'luth-test']));

        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('[name="Product[stock]"]'), 'Le stock ne doit pas être modifiable à l\'édition.');
        self::assertCount(0, $crawler->filter('[name="Product[slug]"]'), 'Le slug ne doit pas être modifiable à l\'édition.');
    }

    public function testStockEtSlugForgesALEditionIgnores(): void
    {
        ProductFactory::createOne(['slug' => 'luth-test', 'name' => 'Luth', 'stock' => 10]);
        $this->connecterAdmin();
        $crawler = $this->client->request('GET', $this->urlAdmin('admin_produits_edit', ['entityId' => 'luth-test']));
        $this->soumettre($this->formulaire($crawler), self::RACINE, ['stock' => '999', 'slug' => 'pirate', 'name' => 'Luth modifié']);

        self::assertResponseRedirects(null, null, 'EasyAdmin accepte les champs en trop : ils sont ignorés.');
        $produit = $this->produit('luth-test');
        self::assertSame('Luth modifié', $produit?->getName(), 'Le nom doit être mis à jour.');
        self::assertSame(10, $produit->getStock(), 'Le stock forgé doit être ignoré.');
        self::assertNull($this->produit('pirate'), 'Aucun produit au slug forgé ne doit exister.');
    }

    public function testEditionDuNomNeReecritPasUnStockModifieParUneVenteConcurrente(): void
    {
        ProductFactory::createOne(['slug' => 'luth-test', 'name' => 'Luth', 'stock' => 10]);
        $this->connecterAdmin();
        $crawler = $this->client->request('GET', $this->urlAdmin('admin_produits_edit', ['entityId' => 'luth-test']));
        $form = $this->formulaire($crawler);

        // Vente concurrente entre l'affichage du formulaire et son envoi.
        self::getContainer()->get(EntityManagerInterface::class)->getConnection()
            ->executeStatement('UPDATE product SET stock = stock - 4 WHERE slug = ?', ['luth-test']);

        $this->soumettre($form, self::RACINE, ['name' => 'Luth renommé']);

        self::assertResponseRedirects();
        $produit = $this->produit('luth-test');
        self::assertSame('Luth renommé', $produit?->getName());
        self::assertSame(6, $produit->getStock(), 'Le formulaire ne doit pas réécrire l\'ancien stock (10).');
    }

    public function testEnvoiDUneImageRenseigneLeNomEtDeposeLeFichier(): void
    {
        ProductFactory::createOne(['slug' => 'luth-test', 'name' => 'Luth']);
        $source = \dirname(__DIR__, 3).'/fixtures/images/products/cajon-flamenco.png';
        $copie = sys_get_temp_dir().'/test-produit-'.bin2hex(random_bytes(4)).'.png';
        self::assertTrue(copy($source, $copie), 'La copie temporaire de l\'image doit réussir.');

        try {
            $this->connecterAdmin();
            $crawler = $this->client->request('GET', $this->urlAdmin('admin_produits_edit', ['entityId' => 'luth-test']));
            $form = $this->formulaire($crawler);
            $valeurs = $this->valeursDuFormulaire($form);
            $valeurs[self::RACINE]['name'] = 'Luth illustré';
            $fichier = new UploadedFile($copie, 'cajon-test.png', 'image/png', null, true);
            $this->client->request($form->getMethod(), $form->getUri(), $valeurs, [self::RACINE => ['imageFile' => ['file' => $fichier]]]);

            self::assertResponseRedirects(null, null, 'L\'envoi valide doit rediriger.');
            $nom = $this->produit('luth-test')?->getImageFilename();
            self::assertNotNull($nom, 'Le nom du fichier doit être enregistré.');
            $chemin = \dirname(__DIR__, 3).'/public/uploads/products/'.$nom;
            $this->fichiersACreer[] = $chemin;
            self::assertFileExists($chemin, 'Le fichier doit être déposé dans public/uploads/products.');
        } finally {
            if (is_file($copie)) {
                unlink($copie);
            }
        }
    }

    public function testProduitDejaCommandeNonSupprime(): void
    {
        $produit = ProductFactory::createOne(['slug' => 'commande-test', 'stock' => 10]);
        $this->passerCommande(null, OrderStatus::PendingPayment, $produit);
        $this->connecterAdmin();
        $this->supprimer('commande-test');

        self::assertResponseStatusCodeSame(303, 'Le refus doit être une redirection 303.');
        self::assertStringContainsString('/admin/produits/commande-test', (string) $this->client->getResponse()->headers->get('Location'));
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'dépubliez-le plutôt');
        self::assertNotNull($this->produit('commande-test'), 'Le produit commandé doit rester en base.');
    }

    public function testProduitJamaisCommandeSupprime(): void
    {
        ProductFactory::createOne(['slug' => 'libre-test']);
        $this->connecterAdmin();
        $this->supprimer('libre-test');

        self::assertResponseRedirects();
        self::assertNull($this->produit('libre-test'), 'Le produit jamais commandé doit être supprimé.');
    }

    public function testScriptDansLaDescriptionAbsentDuDetailAdminEtDeLaPagePublique(): void
    {
        ProductFactory::createOne([
            'slug' => 'xss-test',
            'description' => '<p>Description sûre</p><script>alert("xss-produit")</script>',
        ]);

        $this->client->request('GET', '/produits/xss-test');
        $contenu = (string) $this->client->getResponse()->getContent();
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Description sûre', $contenu);
        self::assertStringNotContainsString('xss-produit', $contenu, 'Script présent sur la page publique.');

        $this->connecterAdmin();
        $this->client->request('GET', $this->urlAdmin('admin_produits_detail', ['entityId' => 'xss-test']));
        $contenu = (string) $this->client->getResponse()->getContent();
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Description sûre', $contenu);
        self::assertStringNotContainsString('xss-produit', $contenu, 'Script présent dans le détail admin.');
    }
}
