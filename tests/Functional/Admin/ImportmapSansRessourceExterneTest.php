<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

/**
 * ADR 0006 : l'importmap ne charge aucun repli depuis un CDN, ni sur le site public ni dans le back-office.
 */
final class ImportmapSansRessourceExterneTest extends AdminWebTestCase
{
    public function testLaPagePubliqueNeChargeAucunPolyfill(): void
    {
        $this->client->request('GET', '/panier');

        $this->assertImportmapSansPolyfill();
    }

    public function testLeBackOfficeNeChargeAucunPolyfill(): void
    {
        $this->connecterAdmin();
        $this->client->request('GET', $this->urlAdmin('admin_commandes_index'));

        $this->assertImportmapSansPolyfill();
    }

    private function assertImportmapSansPolyfill(): void
    {
        self::assertResponseIsSuccessful();
        $contenu = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('<script type="importmap"', $contenu);
        self::assertStringNotContainsString('ga.jspm.io', $contenu);
        self::assertStringNotContainsString('es-module-shims', $contenu);
    }
}
