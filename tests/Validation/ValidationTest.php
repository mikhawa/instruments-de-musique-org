<?php

declare(strict_types=1);

namespace App\Tests\Validation;

use App\Entity\Address;
use App\Entity\Instrument;
use App\Entity\InstrumentFamily;
use App\Entity\Menu;
use App\Entity\MenuItem;
use App\Entity\Product;
use App\Tests\Support\Construction;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Validation avec le validateur réel du conteneur (sans accès base : les contraintes d'unicité sont en intégration).
 */
final class ValidationTest extends KernelTestCase
{
    private ValidatorInterface $validator;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->validator = self::getContainer()->get(ValidatorInterface::class);
    }

    private function menuItem(?InstrumentFamily $famille, ?Instrument $instrument, ?string $url): MenuItem
    {
        return (new MenuItem())
            ->setMenu(new Menu())
            ->setLabel('Entrée')
            ->setTargetFamily($famille)
            ->setTargetInstrument($instrument)
            ->setUrl($url);
    }

    public function testMenuItemSansCibleEstInvalide(): void
    {
        self::assertCount(1, $this->validator->validate($this->menuItem(null, null, null)), '0 cible : une violation attendue.');
    }

    public function testMenuItemAvecDeuxCiblesEstInvalide(): void
    {
        $violations = $this->validator->validate($this->menuItem(new InstrumentFamily(), new Instrument(), null));
        self::assertCount(1, $violations, '2 cibles : une violation attendue.');
        $violations = $this->validator->validate($this->menuItem(new InstrumentFamily(), null, '/panier'));
        self::assertCount(1, $violations, 'Famille + URL : une violation attendue.');
    }

    public function testMenuItemAvecTroisciblesEstInvalide(): void
    {
        self::assertCount(1, $this->validator->validate($this->menuItem(new InstrumentFamily(), new Instrument(), '/panier')), '3 cibles : une violation attendue.');
    }

    public function testMenuItemAvecUneSeuleCibleEstValide(): void
    {
        self::assertCount(0, $this->validator->validate($this->menuItem(new InstrumentFamily(), null, null)), 'Famille seule.');
        self::assertCount(0, $this->validator->validate($this->menuItem(null, new Instrument(), null)), 'Instrument seul.');
        self::assertCount(0, $this->validator->validate($this->menuItem(null, null, '/panier')), 'URL seule.');
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function urlsDeMenu(): iterable
    {
        yield 'javascript' => ['javascript:alert(1)', false];
        yield 'protocole relatif' => ['//exemple.org', false];
        yield 'data' => ['data:text/html,<script>alert(1)</script>', false];
        yield 'ftp' => ['ftp://exemple.org/fichier', false];
        yield 'chemin interne' => ['/panier', true];
        yield 'https' => ['https://exemple.org', true];
        yield 'http avec chemin' => ['http://exemple.org/a/b?c=d', true];
    }

    #[DataProvider('urlsDeMenu')]
    public function testUrlDeMenu(string $url, bool $valide): void
    {
        $violations = $this->validator->validate($this->menuItem(null, null, $url));

        self::assertSame($valide, 0 === \count($violations), \sprintf('L\'URL « %s » devrait être %s.', $url, $valide ? 'valide' : 'refusée'));
    }

    /**
     * @return iterable<string, array{class-string<InstrumentFamily|Instrument|Menu|Product>, string}>
     */
    public static function slugsInvalides(): iterable
    {
        foreach ([InstrumentFamily::class, Instrument::class, Menu::class, Product::class] as $class) {
            foreach (['Cordes', 'cordes--anciennes', 'cordes_', '-cordes', 'cordes-', 'cor des', 'cordés', ''] as $slug) {
                yield $class.' « '.$slug.' »' => [$class, $slug];
            }
        }
    }

    /**
     * @param class-string<InstrumentFamily|Instrument|Menu|Product> $class
     */
    #[DataProvider('slugsInvalides')]
    public function testSlugInvalideEstRefuse(string $class, string $slug): void
    {
        $entity = new $class();
        $entity->setSlug($slug);

        self::assertGreaterThan(0, \count($this->validator->validateProperty($entity, 'slug')), \sprintf('Le slug « %s » doit être refusé.', $slug));
    }

    public function testSlugValideEstAccepte(): void
    {
        $product = (new Product())->setSlug('cordes-anciennes-2');

        self::assertCount(0, $this->validator->validateProperty($product, 'slug'), 'Un slug bien formé est valide.');
    }

    public function testSlugTropLongEstRefuse(): void
    {
        $product = (new Product())->setSlug(str_repeat('a', 151));

        self::assertGreaterThan(0, \count($this->validator->validateProperty($product, 'slug')), 'Au-delà de 150 caractères : refusé.');
    }

    public function testProduitAvecPrixNulEstInvalide(): void
    {
        $product = Construction::product(priceExclVatInCents: 0);

        self::assertGreaterThan(0, \count($this->validator->validateProperty($product, 'priceExclVatInCents')), 'Un prix de 0 est refusé.');
    }

    public function testProduitAvecTauxDeTvaHorsListeEstInvalide(): void
    {
        $product = Construction::product(vatRate: 1900);

        self::assertGreaterThan(0, \count($this->validator->validateProperty($product, 'vatRateBasisPoints')), 'Un taux de 19 % est refusé.');
    }

    public function testProduitAvecTauxBelgesEstValide(): void
    {
        foreach ([0, 600, 1200, 2100] as $taux) {
            self::assertCount(0, $this->validator->validateProperty(Construction::product(vatRate: $taux), 'vatRateBasisPoints'), \sprintf('Le taux %d doit être valide.', $taux));
        }
    }

    private function adresse(string $pays): Address
    {
        return (new Address(Construction::user()))
            ->setFirstName('Jeanne')->setLastName('Dupont')
            ->setLine1('Rue de la Lutherie 12')->setPostalCode('1000')->setCity('Bruxelles')
            ->setCountryCode($pays);
    }

    public function testAdresseAvecPaysInexistantEstInvalide(): void
    {
        self::assertGreaterThan(0, \count($this->validator->validateProperty($this->adresse('XX'), 'countryCode')), 'Le pays XX n\'existe pas.');
    }

    public function testAdresseValide(): void
    {
        self::assertCount(0, $this->validator->validate($this->adresse('be')), 'Le code pays est mis en majuscules et accepté.');
    }
}
