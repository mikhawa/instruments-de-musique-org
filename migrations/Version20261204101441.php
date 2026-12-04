<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Migration ADR 0002 (générée puis retouchée à la main : renommages, défauts, CHECK).
 */
final class Version20261204101441 extends AbstractMigration
{
    public function getDescription(): string
    {
        return "ADR 0002 : TVA, frais de port, adresses, snapshots d'adresses de commande, référence CMD-AAAA-NNNNNN, anonymisation RGPD.";
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(
            (int) $this->connection->fetchOne('SELECT COUNT(*) FROM orders') > 0,
            'Des commandes existent : vider orders / order_item (données de dev) avant de migrer.'
        );

        $this->addSql('CREATE TABLE address (id BINARY(16) NOT NULL, label VARCHAR(50) DEFAULT NULL, first_name VARCHAR(100) NOT NULL, last_name VARCHAR(100) NOT NULL, company VARCHAR(150) DEFAULT NULL, line1 VARCHAR(255) NOT NULL, line2 VARCHAR(255) DEFAULT NULL, postal_code VARCHAR(20) NOT NULL, city VARCHAR(100) NOT NULL, country_code CHAR(2) NOT NULL, phone VARCHAR(30) DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, user_id BINARY(16) NOT NULL, INDEX IDX_D4E6F81A76ED395 (user_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE order_sequence (year SMALLINT UNSIGNED NOT NULL, last_number INT UNSIGNED DEFAULT 0 NOT NULL, PRIMARY KEY (year)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE order_shipping_vat_share (id INT AUTO_INCREMENT NOT NULL, vat_rate_basis_points SMALLINT UNSIGNED NOT NULL, shipping_excl_vat_in_cents INT UNSIGNED NOT NULL, vat_in_cents INT UNSIGNED NOT NULL, order_id BINARY(16) NOT NULL, UNIQUE INDEX uniq_shipping_share_order_rate (order_id, vat_rate_basis_points), INDEX IDX_F7290888D9F6D38 (order_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE shipping_rate (id INT AUTO_INCREMENT NOT NULL, min_items_total_excl_vat_in_cents INT UNSIGNED DEFAULT 0 NOT NULL, price_excl_vat_in_cents INT UNSIGNED NOT NULL, zone_id INT NOT NULL, UNIQUE INDEX uniq_shipping_rate_zone_min (zone_id, min_items_total_excl_vat_in_cents), INDEX IDX_4E50A93B9F2C3FAB (zone_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE shipping_zone (id INT AUTO_INCREMENT NOT NULL, name VARCHAR(100) NOT NULL, position INT DEFAULT 0 NOT NULL, UNIQUE INDEX UNIQ_315756055E237E06 (name), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE shipping_zone_country (country_code CHAR(2) NOT NULL, zone_id INT NOT NULL, INDEX IDX_A214538B9F2C3FAB (zone_id), PRIMARY KEY (country_code)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE address ADD CONSTRAINT FK_D4E6F81A76ED395 FOREIGN KEY (user_id) REFERENCES user (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE order_shipping_vat_share ADD CONSTRAINT FK_F7290888D9F6D38 FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE shipping_rate ADD CONSTRAINT FK_4E50A93B9F2C3FAB FOREIGN KEY (zone_id) REFERENCES shipping_zone (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE shipping_zone_country ADD CONSTRAINT FK_A214538B9F2C3FAB FOREIGN KEY (zone_id) REFERENCES shipping_zone (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE order_item RENAME COLUMN unit_price_in_cents TO unit_price_excl_vat_in_cents');
        $this->addSql('ALTER TABLE order_item ADD line_total_excl_vat_in_cents INT UNSIGNED NOT NULL, ADD line_vat_in_cents INT UNSIGNED NOT NULL, ADD line_total_incl_vat_in_cents INT UNSIGNED NOT NULL, ADD vat_rate_basis_points SMALLINT UNSIGNED NOT NULL');
        $this->addSql('ALTER TABLE orders RENAME COLUMN total_in_cents TO total_incl_vat_in_cents');
        $this->addSql('ALTER TABLE orders ADD reference VARCHAR(20) DEFAULT NULL, ADD shipping_excl_vat_in_cents INT UNSIGNED DEFAULT NULL, ADD shipping_vat_in_cents INT UNSIGNED DEFAULT NULL, ADD total_excl_vat_in_cents INT UNSIGNED DEFAULT 0 NOT NULL, ADD total_vat_in_cents INT UNSIGNED DEFAULT 0 NOT NULL, ADD addresses_anonymized_at DATETIME DEFAULT NULL, ADD shipping_first_name VARCHAR(100) NOT NULL, ADD shipping_last_name VARCHAR(100) NOT NULL, ADD shipping_company VARCHAR(150) DEFAULT NULL, ADD shipping_line1 VARCHAR(255) NOT NULL, ADD shipping_line2 VARCHAR(255) DEFAULT NULL, ADD shipping_postal_code VARCHAR(20) NOT NULL, ADD shipping_city VARCHAR(100) NOT NULL, ADD shipping_country_code CHAR(2) NOT NULL, ADD shipping_phone VARCHAR(30) DEFAULT NULL, ADD billing_first_name VARCHAR(100) NOT NULL, ADD billing_last_name VARCHAR(100) NOT NULL, ADD billing_company VARCHAR(150) DEFAULT NULL, ADD billing_line1 VARCHAR(255) NOT NULL, ADD billing_line2 VARCHAR(255) DEFAULT NULL, ADD billing_postal_code VARCHAR(20) NOT NULL, ADD billing_city VARCHAR(100) NOT NULL, ADD billing_country_code CHAR(2) NOT NULL, ADD billing_phone VARCHAR(30) DEFAULT NULL');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_E52FFDEEAEA34913 ON orders (reference)');
        $this->addSql('CREATE INDEX idx_orders_addresses_anonymized ON orders (addresses_anonymized_at, created_at)');
        $this->addSql('ALTER TABLE product ADD vat_rate_basis_points SMALLINT UNSIGNED DEFAULT 2100 NOT NULL');
        $this->addSql('ALTER TABLE product RENAME COLUMN price_in_cents TO price_excl_vat_in_cents');
        $this->addSql('ALTER TABLE user ADD first_name VARCHAR(100) NOT NULL DEFAULT \'\', ADD last_name VARCHAR(100) NOT NULL DEFAULT \'\', ADD anonymized_at DATETIME DEFAULT NULL');
        $this->addSql('ALTER TABLE user ALTER COLUMN first_name DROP DEFAULT');
        $this->addSql('ALTER TABLE user ALTER COLUMN last_name DROP DEFAULT');
        $this->addSql('ALTER TABLE orders ADD CONSTRAINT chk_orders_totals CHECK (total_incl_vat_in_cents = total_excl_vat_in_cents + total_vat_in_cents)');
        $this->addSql('ALTER TABLE order_item ADD CONSTRAINT chk_order_item_line_totals CHECK (line_total_excl_vat_in_cents = unit_price_excl_vat_in_cents * quantity AND line_total_incl_vat_in_cents = line_total_excl_vat_in_cents + line_vat_in_cents)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE orders DROP CONSTRAINT chk_orders_totals');
        $this->addSql('ALTER TABLE order_item DROP CONSTRAINT chk_order_item_line_totals');
        $this->addSql('ALTER TABLE address DROP FOREIGN KEY FK_D4E6F81A76ED395');
        $this->addSql('ALTER TABLE order_shipping_vat_share DROP FOREIGN KEY FK_F7290888D9F6D38');
        $this->addSql('ALTER TABLE shipping_rate DROP FOREIGN KEY FK_4E50A93B9F2C3FAB');
        $this->addSql('ALTER TABLE shipping_zone_country DROP FOREIGN KEY FK_A214538B9F2C3FAB');
        $this->addSql('DROP TABLE address');
        $this->addSql('DROP TABLE order_sequence');
        $this->addSql('DROP TABLE order_shipping_vat_share');
        $this->addSql('DROP TABLE shipping_rate');
        $this->addSql('DROP TABLE shipping_zone');
        $this->addSql('DROP TABLE shipping_zone_country');
        $this->addSql('DROP INDEX UNIQ_E52FFDEEAEA34913 ON orders');
        $this->addSql('DROP INDEX idx_orders_addresses_anonymized ON orders');
        $this->addSql('ALTER TABLE orders DROP reference, DROP shipping_excl_vat_in_cents, DROP shipping_vat_in_cents, DROP total_excl_vat_in_cents, DROP total_vat_in_cents, DROP addresses_anonymized_at, DROP shipping_first_name, DROP shipping_last_name, DROP shipping_company, DROP shipping_line1, DROP shipping_line2, DROP shipping_postal_code, DROP shipping_city, DROP shipping_country_code, DROP shipping_phone, DROP billing_first_name, DROP billing_last_name, DROP billing_company, DROP billing_line1, DROP billing_line2, DROP billing_postal_code, DROP billing_city, DROP billing_country_code, DROP billing_phone');
        $this->addSql('ALTER TABLE orders RENAME COLUMN total_incl_vat_in_cents TO total_in_cents');
        $this->addSql('ALTER TABLE order_item DROP line_total_excl_vat_in_cents, DROP line_vat_in_cents, DROP line_total_incl_vat_in_cents, DROP vat_rate_basis_points');
        $this->addSql('ALTER TABLE order_item RENAME COLUMN unit_price_excl_vat_in_cents TO unit_price_in_cents');
        $this->addSql('ALTER TABLE product DROP vat_rate_basis_points');
        $this->addSql('ALTER TABLE product RENAME COLUMN price_excl_vat_in_cents TO price_in_cents');
        $this->addSql('ALTER TABLE user DROP first_name, DROP last_name, DROP anonymized_at');
    }
}
