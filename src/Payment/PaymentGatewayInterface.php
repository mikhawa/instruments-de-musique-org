<?php

declare(strict_types=1);

namespace App\Payment;

use App\Entity\Order;

/**
 * Passerelle de paiement : seule dépendance « passerelle » des contrôleurs du tunnel.
 * Le retour du paiement est converti en PaymentResult par le canal propre à chaque passerelle.
 */
interface PaymentGatewayInterface
{
    /**
     * Identifiant court stocké en base (« fake », plus tard « stripe »).
     */
    public function getName(): string;

    /**
     * URL vers laquelle envoyer le client pour payer. Aucune écriture en base.
     */
    public function start(Order $order): string;
}
