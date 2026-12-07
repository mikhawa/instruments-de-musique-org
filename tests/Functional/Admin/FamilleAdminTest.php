<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Entity\InstrumentFamily;
use App\Factory\InstrumentFamilyFactory;

final class FamilleAdminTest extends AdminWebTestCase
{
    private const RACINE = 'InstrumentFamily';

    private function famille(string $slug): ?InstrumentFamily
    {
        return $this->em()->find(InstrumentFamily::class, $slug);
    }

    public function testCreationDUneFamille(): void
    {
        $this->connecterAdmin();
        $crawler = $this->client->request('GET', $this->urlAdmin('admin_familles_new'));
        $this->soumettre($this->formulaire($crawler), self::RACINE, [
            'slug' => 'cordes-frottees',
            'name' => 'Cordes frottées',
            'position' => '2',
            'isPublished' => '1',
        ]);

        self::assertResponseRedirects(null, null, 'La création valide doit rediriger.');
        $famille = $this->famille('cordes-frottees');
        self::assertNotNull($famille, 'La famille doit exister en base.');
        self::assertSame('Cordes frottées', $famille->getName());
        self::assertTrue($famille->isPublished());
    }

    public function testFormulaireDEditionSansChampSlug(): void
    {
        InstrumentFamilyFactory::createOne(['slug' => 'vents']);
        $this->connecterAdmin();
        $crawler = $this->client->request('GET', $this->urlAdmin('admin_familles_edit', ['entityId' => 'vents']));

        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('[name="InstrumentFamily[slug]"]'), 'Le slug ne doit pas être modifiable à l\'édition.');
        self::assertCount(1, $crawler->filter('[name="InstrumentFamily[name]"]'));
    }

    public function testSlugForgeALEditionIgnoreEtInchange(): void
    {
        InstrumentFamilyFactory::createOne(['slug' => 'vents', 'name' => 'Vents']);
        $this->connecterAdmin();
        $crawler = $this->client->request('GET', $this->urlAdmin('admin_familles_edit', ['entityId' => 'vents']));
        $this->soumettre($this->formulaire($crawler), self::RACINE, ['slug' => 'pirate', 'name' => 'Modifié']);

        self::assertResponseRedirects(null, null, 'EasyAdmin accepte les champs en trop : le slug forgé est ignoré.');
        self::assertNull($this->famille('pirate'), 'Aucune entité au slug forgé ne doit exister.');
        self::assertSame('Modifié', $this->famille('vents')?->getName(), 'Le nom doit être mis à jour.');
        self::assertNotNull($this->famille('vents'), 'Le slug d\'origine doit être inchangé.');
    }

    public function testSlugEnDoubleRefuse(): void
    {
        InstrumentFamilyFactory::createOne(['slug' => 'vents', 'name' => 'Vents']);
        $this->connecterAdmin();
        $crawler = $this->client->request('GET', $this->urlAdmin('admin_familles_new'));
        $this->soumettre($this->formulaire($crawler), self::RACINE, ['slug' => 'vents', 'name' => 'Autre']);

        self::assertResponseStatusCodeSame(422, 'Un slug déjà pris doit être refusé proprement.');
        self::assertSame('Vents', $this->famille('vents')?->getName());
    }

    public function testSlugMalFormeRefuse(): void
    {
        $this->connecterAdmin();
        $crawler = $this->client->request('GET', $this->urlAdmin('admin_familles_new'));
        $this->soumettre($this->formulaire($crawler), self::RACINE, ['slug' => 'Mauvais Slug!', 'name' => 'Test']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Le slug ne doit contenir que des minuscules');
        self::assertNull($this->famille('Mauvais Slug!'));
    }

    public function testScriptDansLeTexteRicheAbsentDuPublicEtDuDetailAdmin(): void
    {
        InstrumentFamilyFactory::createOne([
            'slug' => 'percussions',
            'presentation' => '<p>Texte sûr</p><script>alert("charge-xss")</script>',
        ]);

        $this->client->request('GET', '/familles/percussions');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Texte sûr', (string) $this->client->getResponse()->getContent());
        self::assertStringNotContainsString('charge-xss', (string) $this->client->getResponse()->getContent(), 'Le script doit être retiré de la page publique.');

        $this->connecterAdmin();
        $this->client->request('GET', $this->urlAdmin('admin_familles_detail', ['entityId' => 'percussions']));
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Texte sûr', (string) $this->client->getResponse()->getContent());
        self::assertStringNotContainsString('charge-xss', (string) $this->client->getResponse()->getContent(), 'Le script doit être retiré du détail de l\'admin.');
    }
}
