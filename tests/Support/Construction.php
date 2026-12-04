<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Entity\Embeddable\AddressSnapshot;
use App\Entity\Order;
use App\Entity\Product;
use App\Entity\User;
use App\Enum\OrderStatus;
use Symfony\Component\Workflow\Marking;
use Symfony\Component\Workflow\MarkingStore\MethodMarkingStore;

/**
 * Constructeurs d'objets en mémoire (sans base) partagés par les tests.
 */
final class Construction
{
    public static function snapshot(string $country = 'BE'): AddressSnapshot
    {
        return new AddressSnapshot('Jeanne', 'Dupont', 'Atelier SRL', 'Rue de la Lutherie 12', 'Bte 3', '1000', 'Bruxelles', $country, '+3225551234');
    }

    public static function user(string $email = 'jeanne@exemple.org'): User
    {
        return (new User())
            ->setEmail($email)
            ->setPassword('hash')
            ->setFirstName('Jeanne')
            ->setLastName('Dupont');
    }

    public static function order(?User $user = null, string $country = 'BE'): Order
    {
        return new Order($user ?? self::user(), self::snapshot($country), self::snapshot($country));
    }

    public static function product(string $slug = 'violon-ancien', int $priceExclVatInCents = 1999, int $vatRate = 2100, string $name = 'Violon ancien'): Product
    {
        return (new Product())
            ->setSlug($slug)
            ->setName($name)
            ->setPriceExclVatInCents($priceExclVatInCents)
            ->setVatRateBasisPoints($vatRate)
            ->setImageFilename($slug.'.jpg');
    }

    /**
     * Place la commande dans l'état voulu par le vrai MethodMarkingStore du workflow (état unique, propriété « status »),
     * c'est-à-dire par le chemin que suit le workflow, sans appeler setStatus() directement.
     */
    public static function placerDansLEtat(Order $order, OrderStatus $status): Order
    {
        (new MethodMarkingStore(true, 'status'))->setMarking($order, new Marking([$status->value => 1]));

        return $order;
    }
}
