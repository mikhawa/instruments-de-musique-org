<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\Menu;
use App\Entity\MenuItem;
use App\Factory\InstrumentFactory;
use App\Factory\InstrumentFamilyFactory;
use App\Factory\MenuFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Tests\Support\IntegrationTestCase;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Symfony\Component\Uid\Uuid;

final class SuppressionsEtContraintesTest extends IntegrationTestCase
{
    public function testSupprimerUneFamilleAvecInstrumentsEstRefuse(): void
    {
        $instrument = InstrumentFactory::createOne();
        $famille = $instrument->getFamily();
        self::assertNotNull($famille, 'L\'instrument doit avoir une famille.');

        $this->expectException(ForeignKeyConstraintViolationException::class);
        $this->connection()->executeStatement('DELETE FROM instrument_family WHERE slug = ?', [$famille->getSlug()]);
    }

    public function testSupprimerUneFamilleSansInstrumentEstAccepte(): void
    {
        $famille = InstrumentFamilyFactory::createOne();

        $this->connection()->executeStatement('DELETE FROM instrument_family WHERE slug = ?', [$famille->getSlug()]);

        self::assertSame(0, (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM instrument_family'), 'La famille vide doit pouvoir être supprimée.');
    }

    public function testSupprimerUnInstrumentMetLeProduitLieANull(): void
    {
        $instrument = InstrumentFactory::createOne();
        $produit = ProductFactory::createOne(['instrument' => $instrument]);

        $this->connection()->executeStatement('DELETE FROM instrument WHERE slug = ?', [$instrument->getSlug()]);

        self::assertNull(
            $this->connection()->fetchOne('SELECT instrument_slug FROM product WHERE slug = ?', [$produit->getSlug()]),
            'product.instrument_slug doit passer à NULL (SET NULL).',
        );
    }

    public function testSupprimerUnProduitCommandeMetLaLigneANullEtGardeLeSnapshot(): void
    {
        $order = $this->persistOrder();
        $ligne = $order->getItems()->first();
        self::assertNotFalse($ligne, 'La commande doit contenir une ligne.');
        $produitLigne = $ligne->getProduct();
        self::assertNotNull($produitLigne, 'La ligne doit référencer son produit.');
        $slug = $produitLigne->getSlug();

        $this->connection()->executeStatement('DELETE FROM product WHERE slug = ?', [$slug]);

        self::assertSame(
            1,
            (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM order_item WHERE product_slug IS NULL'),
            'order_item.product_slug doit passer à NULL pour la ligne du produit supprimé.',
        );
        self::assertSame(
            2,
            (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM order_item'),
            'Aucune ligne de commande ne doit disparaître : ce sont des archives.',
        );
        self::assertNotEmpty(
            $this->connection()->fetchOne('SELECT product_name FROM order_item WHERE product_slug IS NULL'),
            'Le nom du produit (snapshot) doit rester.',
        );
    }

    public function testSupprimerUnMenuSupprimeSesEntrees(): void
    {
        $menu = MenuFactory::createOne();
        $famille = InstrumentFamilyFactory::createOne();
        $em = $this->em();
        $managed = $em->find(Menu::class, $menu->getSlug());
        self::assertNotNull($managed, 'Le menu doit être retrouvé.');
        $managed->addItem((new MenuItem())->setLabel('Cordes')->setTargetFamily($famille));
        $managed->addItem((new MenuItem())->setLabel('Panier')->setUrl('/panier'));
        $em->flush();
        self::assertSame(2, (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM menu_item'), 'Pré-condition : deux entrées.');

        $this->connection()->executeStatement('DELETE FROM menu WHERE slug = ?', [$menu->getSlug()]);

        self::assertSame(0, (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM menu_item'), 'Les entrées doivent être supprimées en cascade.');
    }

    public function testMenuItemAvecDeuxCiblesEstRejeteParLeCheckSql(): void
    {
        $menu = MenuFactory::createOne();
        $instrument = InstrumentFactory::createOne();
        $famille = $instrument->getFamily();
        self::assertNotNull($famille, 'L\'instrument doit avoir une famille.');

        try {
            $this->connection()->executeStatement(
                'INSERT INTO menu_item (label, position, is_published, menu_slug, family_slug, instrument_slug) VALUES (?, 0, 1, ?, ?, ?)',
                ['Double', $menu->getSlug(), $famille->getSlug(), $instrument->getSlug()],
            );
            self::fail('Le CHECK chk_menu_item_single_target aurait dû rejeter l\'insertion.');
        } catch (DriverException $e) {
            self::assertStringContainsString('chk_menu_item_single_target', $e->getMessage(), 'Le rejet doit venir du CHECK attendu.');
        }
    }

    public function testMenuItemSansAucuneCibleEstRejeteParLeCheckSql(): void
    {
        $menu = MenuFactory::createOne();

        $this->expectException(DriverException::class);
        $this->connection()->executeStatement(
            'INSERT INTO menu_item (label, position, is_published, menu_slug) VALUES (?, 0, 1, ?)',
            ['Vide', $menu->getSlug()],
        );
    }

    /**
     * @param array<string, mixed> $totaux
     */
    private function insererCommande(array $totaux): void
    {
        $user = UserFactory::createOne();
        $colonnes = [
            'id' => Uuid::v7()->toBinary(), 'status' => 'cart',
            'created_at' => '2026-12-04 10:00:00', 'updated_at' => '2026-12-04 10:00:00', 'user_id' => $user->getId()->toBinary(),
        ];
        foreach (['shipping', 'billing'] as $prefixe) {
            $colonnes += [
                $prefixe.'_first_name' => 'Jeanne', $prefixe.'_last_name' => 'Dupont', $prefixe.'_line1' => 'Rue 1',
                $prefixe.'_postal_code' => '1000', $prefixe.'_city' => 'Bruxelles', $prefixe.'_country_code' => 'BE',
            ];
        }
        $colonnes += $totaux;

        $this->connection()->insert('orders', $colonnes);
    }

    public function testCommandeATotauxIncoherentsEstRejeteeParLeCheckSql(): void
    {
        try {
            $this->insererCommande(['total_excl_vat_in_cents' => 1000, 'total_vat_in_cents' => 210, 'total_incl_vat_in_cents' => 1300]);
            self::fail('Le CHECK chk_orders_totals aurait dû rejeter l\'insertion.');
        } catch (DriverException $e) {
            self::assertStringContainsString('chk_orders_totals', $e->getMessage(), 'Le rejet doit venir du CHECK attendu.');
        }
    }

    public function testCommandeATotauxCoherentsEstAcceptee(): void
    {
        $this->insererCommande(['total_excl_vat_in_cents' => 1000, 'total_vat_in_cents' => 210, 'total_incl_vat_in_cents' => 1210]);

        self::assertSame(1, (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM orders'), 'La commande cohérente doit être insérée.');
    }

    public function testLigneDeCommandeAMontantsIncoherentsEstRejeteeParLeCheckSql(): void
    {
        $order = $this->persistOrder();

        try {
            $this->connection()->executeStatement(
                'UPDATE order_item SET line_total_incl_vat_in_cents = line_total_incl_vat_in_cents + 1 WHERE order_id = ?',
                [$order->getId()->toBinary()],
            );
            self::fail('Le CHECK chk_order_item_line_totals aurait dû rejeter la modification.');
        } catch (DriverException $e) {
            self::assertStringContainsString('chk_order_item_line_totals', $e->getMessage(), 'Le rejet doit venir du CHECK attendu.');
        }
    }
}
