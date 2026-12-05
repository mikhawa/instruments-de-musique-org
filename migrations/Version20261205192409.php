<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Étape 10 (ADR 0004) : traces du paiement sur orders, index unique et deux CHECK écrits à la main.
 */
final class Version20261205192409 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Étape 10 : passerelle, référence et date de paiement des commandes (index unique et CHECK de cohérence).';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(
            (int) $this->connection->fetchOne("SELECT COUNT(*) FROM orders WHERE status IN ('paid', 'shipped', 'refunded')") > 0,
            'Des commandes payées, expédiées ou remboursées existent sans date de paiement : recharger les fixtures (doctrine:fixtures:load -n) avant de migrer.'
        );

        $this->addSql('ALTER TABLE orders ADD payment_gateway VARCHAR(20) DEFAULT NULL, ADD payment_reference VARCHAR(64) DEFAULT NULL, ADD paid_at DATETIME DEFAULT NULL');
        $this->addSql('CREATE UNIQUE INDEX uniq_orders_payment ON orders (payment_gateway, payment_reference)');
        $this->addSql('ALTER TABLE orders ADD CONSTRAINT chk_orders_payment_complete CHECK ((payment_gateway IS NULL AND payment_reference IS NULL AND paid_at IS NULL) OR (payment_gateway IS NOT NULL AND payment_reference IS NOT NULL AND paid_at IS NOT NULL))');
        $this->addSql("ALTER TABLE orders ADD CONSTRAINT chk_orders_paid_status CHECK ((status IN ('paid', 'shipped', 'refunded')) = (paid_at IS NOT NULL))");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE orders DROP CONSTRAINT chk_orders_paid_status');
        $this->addSql('ALTER TABLE orders DROP CONSTRAINT chk_orders_payment_complete');
        $this->addSql('DROP INDEX uniq_orders_payment ON orders');
        $this->addSql('ALTER TABLE orders DROP payment_gateway, DROP payment_reference, DROP paid_at');
    }
}
