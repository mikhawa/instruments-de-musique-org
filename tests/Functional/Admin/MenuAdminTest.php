<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Entity\MenuItem;
use App\Factory\InstrumentFamilyFactory;
use App\Factory\MenuFactory;
use App\Factory\MenuItemFactory;

/**
 * Entrées de menu : « exactement une cible » et URL limitée aux chemins internes ou http(s).
 */
final class MenuAdminTest extends AdminWebTestCase
{
    private const RACINE = 'MenuItem';

    private function nombreDEntrees(): int
    {
        return (int) $this->em()->getConnection()->fetchOne('SELECT COUNT(*) FROM menu_item');
    }

    /**
     * @param array<string, mixed> $champs
     */
    private function posterEntree(array $champs): void
    {
        $crawler = $this->client->request('GET', $this->urlAdmin('admin_entrees_menu_new'));
        $this->soumettre($this->formulaire($crawler), self::RACINE, $champs + ['label' => 'Entrée', 'position' => '0', 'isPublished' => '1']);
    }

    public function testAucuneCibleRefusee(): void
    {
        $menu = MenuFactory::createOne();
        $this->connecterAdmin();
        $this->posterEntree(['menu' => ['autocomplete' => $menu->getSlug()]]);

        self::assertResponseStatusCodeSame(422, 'Une entrée sans cible doit être refusée.');
        self::assertSelectorTextContains('body', 'exactement une cible');
        self::assertSame(0, $this->nombreDEntrees());
    }

    public function testDeuxCiblesRefusees(): void
    {
        $menu = MenuFactory::createOne();
        $famille = InstrumentFamilyFactory::createOne(['slug' => 'cordes']);
        $this->connecterAdmin();
        $this->posterEntree(['menu' => ['autocomplete' => $menu->getSlug()], 'targetFamily' => ['autocomplete' => $famille->getSlug()], 'url' => '/contact']);

        self::assertResponseStatusCodeSame(422, 'Une entrée à deux cibles doit être refusée.');
        self::assertSelectorTextContains('body', 'exactement une cible');
        self::assertSame(0, $this->nombreDEntrees());
    }

    public function testUrlJavascriptRefusee(): void
    {
        $menu = MenuFactory::createOne();
        $this->connecterAdmin();
        $this->posterEntree(['menu' => ['autocomplete' => $menu->getSlug()], 'url' => 'javascript:alert(1)']);

        self::assertResponseStatusCodeSame(422, 'Une URL javascript: doit être refusée.');
        self::assertSame(0, $this->nombreDEntrees());
    }

    public function testUrlInterneAcceptee(): void
    {
        $menu = MenuFactory::createOne();
        $this->connecterAdmin();
        $this->posterEntree(['menu' => ['autocomplete' => $menu->getSlug()], 'url' => '/familles/cordes']);

        self::assertResponseRedirects(null, null, 'Un chemin interne doit être accepté.');
        self::assertSame(1, $this->nombreDEntrees());
        $entree = $this->em()->getRepository(MenuItem::class)->findOneBy([]);
        self::assertSame('/familles/cordes', $entree?->getUrl());
    }

    public function testUneSeuleCibleFamilleAcceptee(): void
    {
        $menu = MenuFactory::createOne();
        $famille = InstrumentFamilyFactory::createOne(['slug' => 'cordes']);
        $this->connecterAdmin();
        $this->posterEntree(['menu' => ['autocomplete' => $menu->getSlug()], 'targetFamily' => ['autocomplete' => $famille->getSlug()]]);

        self::assertResponseRedirects();
        self::assertSame(1, $this->nombreDEntrees());
    }

    public function testDetailDUnMenuProposeLesEntreesFiltrees(): void
    {
        $menu = MenuFactory::createOne(['slug' => 'principal']);
        $autre = MenuFactory::createOne(['slug' => 'autre']);
        MenuItemFactory::createOne(['menu' => $menu, 'label' => 'Entrée du principal']);
        MenuItemFactory::createOne(['menu' => $autre, 'label' => 'Entrée de l\'autre']);
        $this->connecterAdmin();

        $crawler = $this->client->request('GET', $this->urlAdmin('admin_menus_detail', ['entityId' => 'principal']));
        self::assertResponseIsSuccessful();
        $lien = $crawler->selectLink('Voir les entrées');
        self::assertCount(1, $lien, 'Le lien « Voir les entrées » doit figurer dans le détail.');

        $href = (string) $lien->attr('href');
        self::assertStringContainsString('/admin/entrees-de-menu', $href);
        $requete = [];
        parse_str((string) parse_url($href, \PHP_URL_QUERY), $requete);
        self::assertSame(['menu' => ['comparison' => '=', 'value' => 'principal']], $requete['filters'] ?? null);

        $this->client->request('GET', $href);
        self::assertResponseIsSuccessful();
        $contenu = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('Entrée du principal', $contenu);
        self::assertStringNotContainsString('Entrée de l\'autre', $contenu, 'Seules les entrées du menu doivent être listées.');
    }

    public function testSuppressionDUnMenuDemandeConfirmation(): void
    {
        MenuFactory::createOne(['slug' => 'principal']);
        $this->connecterAdmin();

        $crawler = $this->client->request('GET', $this->urlAdmin('admin_menus_detail', ['entityId' => 'principal']));
        self::assertResponseIsSuccessful();
        self::assertStringContainsString(
            'Les entrées de ce menu seront supprimées.',
            (string) $this->client->getResponse()->getContent(),
            'Le message de confirmation de suppression doit figurer sur l\'action.',
        );
        self::assertGreaterThan(0, $crawler->filter('.action-delete')->count());
    }
}
