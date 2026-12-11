<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Entity\Instrument;
use App\Factory\InstrumentFactory;
use App\Factory\InstrumentFamilyFactory;

final class InstrumentAdminTest extends AdminWebTestCase
{
    private const RACINE = 'Instrument';

    private function instrument(string $slug): ?Instrument
    {
        return $this->em()->find(Instrument::class, $slug);
    }

    public function testCreationDUnInstrument(): void
    {
        InstrumentFamilyFactory::createOne(['slug' => 'cordes']);
        $this->connecterAdmin();
        $crawler = $this->client->request('GET', $this->urlAdmin('admin_instruments_new'));
        $this->soumettre($this->formulaire($crawler), self::RACINE, [
            'slug' => 'violon',
            'name' => 'Violon',
            'family' => ['autocomplete' => 'cordes'],
            'position' => '1',
            'isPublished' => '1',
        ]);

        self::assertResponseRedirects(null, null, 'La création valide doit rediriger.');
        $instrument = $this->instrument('violon');
        self::assertNotNull($instrument, 'L\'instrument doit exister en base.');
        self::assertSame('cordes', $instrument->getFamily()?->getSlug());
    }

    public function testFormulaireDEditionSansChampSlug(): void
    {
        InstrumentFactory::createOne(['slug' => 'violon']);
        $this->connecterAdmin();
        $crawler = $this->client->request('GET', $this->urlAdmin('admin_instruments_edit', ['entityId' => 'violon']));

        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('[name="Instrument[slug]"]'), 'Le slug ne doit pas être modifiable à l\'édition.');
    }

    public function testSlugForgeALEditionIgnoreEtInchange(): void
    {
        InstrumentFactory::createOne(['slug' => 'violon', 'name' => 'Violon']);
        $this->connecterAdmin();
        $crawler = $this->client->request('GET', $this->urlAdmin('admin_instruments_edit', ['entityId' => 'violon']));
        $this->soumettre($this->formulaire($crawler), self::RACINE, ['slug' => 'pirate', 'name' => 'Modifié']);

        self::assertResponseRedirects(null, null, 'EasyAdmin accepte les champs en trop : le slug forgé est ignoré.');
        self::assertNull($this->instrument('pirate'), 'Aucune entité au slug forgé ne doit exister.');
        self::assertSame('Modifié', $this->instrument('violon')?->getName(), 'Le nom doit être mis à jour.');
        self::assertNotNull($this->instrument('violon'), 'Le slug d\'origine doit être inchangé.');
    }

    public function testSlugEnDoubleRefuse(): void
    {
        $existant = InstrumentFactory::createOne(['slug' => 'violon', 'name' => 'Violon']);
        $this->connecterAdmin();
        $crawler = $this->client->request('GET', $this->urlAdmin('admin_instruments_new'));
        $this->soumettre($this->formulaire($crawler), self::RACINE, [
            'slug' => 'violon',
            'name' => 'Autre',
            'family' => ['autocomplete' => $existant->getFamily()?->getSlug()],
        ]);

        self::assertResponseStatusCodeSame(422, 'Un slug déjà pris doit être refusé proprement.');
        self::assertSame('Violon', $this->instrument('violon')?->getName());
    }

    public function testSlugMalFormeRefuse(): void
    {
        $famille = InstrumentFamilyFactory::createOne(['slug' => 'cordes']);
        $this->connecterAdmin();
        $crawler = $this->client->request('GET', $this->urlAdmin('admin_instruments_new'));
        $this->soumettre($this->formulaire($crawler), self::RACINE, [
            'slug' => 'Mauvais Slug!',
            'name' => 'Test',
            'family' => ['autocomplete' => $famille->getSlug()],
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Le slug ne doit contenir que des minuscules');
    }

    public function testScriptDansLesTextesRichesAbsentDuPublicEtDuDetailAdmin(): void
    {
        InstrumentFactory::createOne([
            'slug' => 'luth',
            'presentation' => '<p>Présentation sûre</p><script>alert("xss-presentation")</script>',
            'history' => '<p>Histoire sûre</p><script>alert("xss-histoire")</script>',
        ]);

        $this->client->request('GET', '/instruments/luth');
        $contenu = (string) $this->client->getResponse()->getContent();
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Histoire sûre', $contenu);
        self::assertStringNotContainsString('xss-presentation', $contenu, 'Script de présentation présent sur la page publique.');
        self::assertStringNotContainsString('xss-histoire', $contenu, 'Script d\'histoire présent sur la page publique.');

        $this->connecterAdmin();
        $this->client->request('GET', $this->urlAdmin('admin_instruments_detail', ['entityId' => 'luth']));
        $contenu = (string) $this->client->getResponse()->getContent();
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Histoire sûre', $contenu);
        self::assertStringNotContainsString('xss-presentation', $contenu);
        self::assertStringNotContainsString('xss-histoire', $contenu);
    }
}
