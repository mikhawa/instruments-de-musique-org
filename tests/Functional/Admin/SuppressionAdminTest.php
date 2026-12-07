<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Controller\Admin\InstrumentCrudController;
use App\Controller\Admin\InstrumentFamilyCrudController;
use App\Entity\Instrument;
use App\Entity\InstrumentFamily;
use App\Factory\InstrumentFactory;
use App\Factory\InstrumentFamilyFactory;
use App\Factory\MenuItemFactory;

final class SuppressionAdminTest extends AdminWebTestCase
{
    /**
     * Poste la suppression avec le jeton de la session (EasyAdmin 5 : « ea-delete-<contrôleur> »).
     *
     * @param class-string $controleur
     */
    private function supprimer(string $route, string $id, string $controleur): void
    {
        // Une première requête ouvre la session dont on tire le jeton.
        $this->client->request('GET', $this->urlAdmin('admin'));
        $jeton = $this->jetonCsrfDeLaSession('ea-delete-'.$controleur);
        $this->client->request('POST', $this->urlAdmin($route, ['entityId' => $id]), ['token' => $jeton]);
    }

    public function testFamilleAvecInstrumentsNonSupprimee(): void
    {
        $famille = InstrumentFamilyFactory::createOne(['slug' => 'cordes']);
        InstrumentFactory::createOne(['family' => $famille]);
        $this->connecterAdmin();
        $this->supprimer('admin_familles_delete', 'cordes', InstrumentFamilyCrudController::class);

        self::assertResponseStatusCodeSame(303, 'Le refus doit être une redirection 303, pas une 409.');
        self::assertStringContainsString('/admin/familles/cordes', (string) $this->client->getResponse()->headers->get('Location'));
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'Cette famille contient 1 instrument(s)');
        self::assertNotNull($this->em()->find(InstrumentFamily::class, 'cordes'), 'La famille doit rester en base.');
    }

    public function testFamilleSansLienSupprimee(): void
    {
        InstrumentFamilyFactory::createOne(['slug' => 'orpheline']);
        $this->connecterAdmin();
        $this->supprimer('admin_familles_delete', 'orpheline', InstrumentFamilyCrudController::class);

        self::assertResponseRedirects();
        self::assertNull($this->em()->find(InstrumentFamily::class, 'orpheline'), 'La famille sans lien doit être supprimée.');
    }

    public function testInstrumentCibleDUneEntreeDeMenuBloque(): void
    {
        $instrument = InstrumentFactory::createOne(['slug' => 'violon']);
        MenuItemFactory::createOne(['targetInstrument' => $instrument, 'url' => null]);
        $this->connecterAdmin();
        $this->supprimer('admin_instruments_delete', 'violon', InstrumentCrudController::class);

        self::assertResponseStatusCodeSame(303);
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'cible de 1 entrée(s) de menu');
        self::assertNotNull($this->em()->find(Instrument::class, 'violon'), 'L\'instrument doit rester en base.');
    }

    public function testActionDeSuppressionEnMasseAbsenteDeLIndex(): void
    {
        InstrumentFamilyFactory::createOne();
        $this->connecterAdmin();
        foreach (['admin_familles_index', 'admin_instruments_index', 'admin_menus_index', 'admin_entrees_menu_index'] as $route) {
            $crawler = $this->client->request('GET', $this->urlAdmin($route));
            self::assertResponseIsSuccessful();
            self::assertCount(0, $crawler->filter('.action-batchDelete, [data-action-name="batchDelete"], .form-batch-checkbox'), $route.' ne doit pas proposer la suppression en masse.');
            self::assertStringNotContainsString('batchDelete', (string) $this->client->getResponse()->getContent());
        }
    }
}
