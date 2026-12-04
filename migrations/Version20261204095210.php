<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261204095210 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Modèle de données initial : familles, instruments, menus, produits, utilisateurs, commandes, lignes de commande, file Messenger, et contrainte CHECK de cible unique sur menu_item.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE instrument (slug VARCHAR(150) NOT NULL, name VARCHAR(150) NOT NULL, presentation LONGTEXT DEFAULT NULL, history LONGTEXT DEFAULT NULL, image_filename VARCHAR(255) DEFAULT NULL, position INT DEFAULT 0 NOT NULL, is_published TINYINT DEFAULT 0 NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, family_slug VARCHAR(150) NOT NULL, INDEX idx_instrument_family_position (family_slug, position), INDEX idx_instrument_published (is_published), INDEX IDX_3CBF69DDECEA3946 (family_slug), PRIMARY KEY (slug)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE instrument_family (slug VARCHAR(150) NOT NULL, name VARCHAR(150) NOT NULL, presentation LONGTEXT DEFAULT NULL, image_filename VARCHAR(255) DEFAULT NULL, position INT DEFAULT 0 NOT NULL, is_published TINYINT DEFAULT 0 NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, INDEX idx_family_published_position (is_published, position), PRIMARY KEY (slug)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE menu (slug VARCHAR(150) NOT NULL, name VARCHAR(150) NOT NULL, position INT DEFAULT 0 NOT NULL, is_published TINYINT DEFAULT 0 NOT NULL, family_slug VARCHAR(150) DEFAULT NULL, INDEX IDX_7D053A93ECEA3946 (family_slug), PRIMARY KEY (slug)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE menu_item (id INT AUTO_INCREMENT NOT NULL, label VARCHAR(100) NOT NULL, url VARCHAR(255) DEFAULT NULL, position INT DEFAULT 0 NOT NULL, is_published TINYINT DEFAULT 1 NOT NULL, menu_slug VARCHAR(150) NOT NULL, family_slug VARCHAR(150) DEFAULT NULL, instrument_slug VARCHAR(150) DEFAULT NULL, INDEX idx_menu_item_menu_position (menu_slug, position), INDEX IDX_D754D55050D26B2C (menu_slug), INDEX IDX_D754D550ECEA3946 (family_slug), INDEX IDX_D754D5504F0228CA (instrument_slug), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE order_item (id INT AUTO_INCREMENT NOT NULL, product_name VARCHAR(255) NOT NULL, product_image VARCHAR(255) DEFAULT NULL, unit_price_in_cents INT UNSIGNED NOT NULL, quantity INT UNSIGNED NOT NULL, order_id BINARY(16) NOT NULL, product_slug VARCHAR(150) DEFAULT NULL, INDEX IDX_52EA1F098D9F6D38 (order_id), INDEX IDX_52EA1F091575B9C3 (product_slug), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE orders (id BINARY(16) NOT NULL, status VARCHAR(32) NOT NULL, total_in_cents INT UNSIGNED DEFAULT 0 NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, user_id BINARY(16) NOT NULL, INDEX idx_orders_user_created (user_id, created_at), INDEX idx_orders_status (status), INDEX IDX_E52FFDEEA76ED395 (user_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE product (slug VARCHAR(150) NOT NULL, name VARCHAR(255) NOT NULL, description LONGTEXT DEFAULT NULL, price_in_cents INT UNSIGNED NOT NULL, stock INT UNSIGNED DEFAULT 0 NOT NULL, image_filename VARCHAR(255) DEFAULT NULL, is_published TINYINT DEFAULT 0 NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, instrument_slug VARCHAR(150) DEFAULT NULL, INDEX idx_product_published (is_published), INDEX IDX_D34A04AD4F0228CA (instrument_slug), PRIMARY KEY (slug)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE user (id BINARY(16) NOT NULL, email VARCHAR(180) NOT NULL, roles JSON NOT NULL, password VARCHAR(255) NOT NULL, created_at DATETIME NOT NULL, UNIQUE INDEX UNIQ_8D93D649E7927C74 (email), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE messenger_messages (id BIGINT AUTO_INCREMENT NOT NULL, body LONGTEXT NOT NULL, headers LONGTEXT NOT NULL, queue_name VARCHAR(190) NOT NULL, created_at DATETIME NOT NULL, available_at DATETIME NOT NULL, delivered_at DATETIME DEFAULT NULL, INDEX IDX_75EA56E0FB7336F0E3BD61CE16BA31DBBF396750 (queue_name, available_at, delivered_at, id), PRIMARY KEY (id))');
        $this->addSql('ALTER TABLE instrument ADD CONSTRAINT FK_3CBF69DDECEA3946 FOREIGN KEY (family_slug) REFERENCES instrument_family (slug) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE menu ADD CONSTRAINT FK_7D053A93ECEA3946 FOREIGN KEY (family_slug) REFERENCES instrument_family (slug) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE menu_item ADD CONSTRAINT FK_D754D55050D26B2C FOREIGN KEY (menu_slug) REFERENCES menu (slug) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE menu_item ADD CONSTRAINT FK_D754D550ECEA3946 FOREIGN KEY (family_slug) REFERENCES instrument_family (slug) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE menu_item ADD CONSTRAINT FK_D754D5504F0228CA FOREIGN KEY (instrument_slug) REFERENCES instrument (slug) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE order_item ADD CONSTRAINT FK_52EA1F098D9F6D38 FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE order_item ADD CONSTRAINT FK_52EA1F091575B9C3 FOREIGN KEY (product_slug) REFERENCES product (slug) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE orders ADD CONSTRAINT FK_E52FFDEEA76ED395 FOREIGN KEY (user_id) REFERENCES user (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE product ADD CONSTRAINT FK_D34A04AD4F0228CA FOREIGN KEY (instrument_slug) REFERENCES instrument (slug) ON DELETE SET NULL');
        // Contrainte non gérée par Doctrine : exactement une cible parmi famille, instrument et URL (ADR 0001, §3.4 du schéma).
        $this->addSql('ALTER TABLE menu_item ADD CONSTRAINT chk_menu_item_single_target CHECK ((family_slug IS NOT NULL) + (instrument_slug IS NOT NULL) + (url IS NOT NULL) = 1)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE menu_item DROP CONSTRAINT chk_menu_item_single_target');
        $this->addSql('ALTER TABLE instrument DROP FOREIGN KEY FK_3CBF69DDECEA3946');
        $this->addSql('ALTER TABLE menu DROP FOREIGN KEY FK_7D053A93ECEA3946');
        $this->addSql('ALTER TABLE menu_item DROP FOREIGN KEY FK_D754D55050D26B2C');
        $this->addSql('ALTER TABLE menu_item DROP FOREIGN KEY FK_D754D550ECEA3946');
        $this->addSql('ALTER TABLE menu_item DROP FOREIGN KEY FK_D754D5504F0228CA');
        $this->addSql('ALTER TABLE order_item DROP FOREIGN KEY FK_52EA1F098D9F6D38');
        $this->addSql('ALTER TABLE order_item DROP FOREIGN KEY FK_52EA1F091575B9C3');
        $this->addSql('ALTER TABLE orders DROP FOREIGN KEY FK_E52FFDEEA76ED395');
        $this->addSql('ALTER TABLE product DROP FOREIGN KEY FK_D34A04AD4F0228CA');
        $this->addSql('DROP TABLE instrument');
        $this->addSql('DROP TABLE instrument_family');
        $this->addSql('DROP TABLE menu');
        $this->addSql('DROP TABLE menu_item');
        $this->addSql('DROP TABLE order_item');
        $this->addSql('DROP TABLE orders');
        $this->addSql('DROP TABLE product');
        $this->addSql('DROP TABLE user');
        $this->addSql('DROP TABLE messenger_messages');
    }
}
