<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Expédition : transporteur, numéro de suivi et date d'expédition sur `orders` (ADR 0005 §14),
 * avec trois CHECK qui verrouillent la cohérence avec le statut.
 */
final class Version20261206091128 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Colonnes d\'expédition de orders (carrier, tracking_number, shipped_at) et contraintes CHECK';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE orders ADD carrier VARCHAR(20) DEFAULT NULL, ADD tracking_number VARCHAR(64) DEFAULT NULL, ADD shipped_at DATETIME DEFAULT NULL');

        // Reprise des commandes déjà expédiées (bases de dev) avant la pose des CHECK.
        $this->addSql("UPDATE orders SET shipped_at = updated_at, carrier = 'other', tracking_number = 'NON-RENSEIGNE' WHERE status = 'shipped'");

        // Une commande « shipped » a une date d'expédition ; celle-ci n'existe que pour « shipped » ou « refunded ».
        $this->addSql("ALTER TABLE orders ADD CONSTRAINT chk_orders_shipped_status CHECK ((status <> 'shipped' OR shipped_at IS NOT NULL) AND (shipped_at IS NULL OR status IN ('shipped', 'refunded')))");
        // Transporteur et date d'expédition vont ensemble.
        $this->addSql('ALTER TABLE orders ADD CONSTRAINT chk_orders_carrier_shipped CHECK ((carrier IS NULL) = (shipped_at IS NULL))');
        // Pas de numéro sans transporteur ; numéro obligatoire sauf adresses anonymisées (RGPD).
        $this->addSql('ALTER TABLE orders ADD CONSTRAINT chk_orders_tracking CHECK ((tracking_number IS NULL OR carrier IS NOT NULL) AND (shipped_at IS NULL OR tracking_number IS NOT NULL OR addresses_anonymized_at IS NOT NULL))');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE orders DROP CONSTRAINT chk_orders_tracking');
        $this->addSql('ALTER TABLE orders DROP CONSTRAINT chk_orders_carrier_shipped');
        $this->addSql('ALTER TABLE orders DROP CONSTRAINT chk_orders_shipped_status');
        $this->addSql('ALTER TABLE orders DROP carrier, DROP tracking_number, DROP shipped_at');
    }
}
