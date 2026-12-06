<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shipping;

use App\Shipping\Carrier;
use App\Shipping\ShipmentDetails;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ShipmentDetailsTest extends TestCase
{
    public function testNormaliseLeNumero(): void
    {
        $details = ShipmentDetails::fromInput(Carrier::Bpost, ' 6a 123-456 ');

        self::assertSame('6A123-456', $details->trackingNumber);
        self::assertSame(Carrier::Bpost, $details->carrier);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function numerosInvalides(): iterable
    {
        yield 'vide' => [''];
        yield 'espaces seuls' => ['   '];
        yield '3 caractères' => ['AB1'];
        yield '41 caractères' => [str_repeat('A', 41)];
        yield 'caractère interdit' => ['AB12/34'];
        yield 'tiret en tête' => ['-ABC123'];
    }

    #[DataProvider('numerosInvalides')]
    public function testRefuseUnNumeroInvalide(string $numero): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new ShipmentDetails(Carrier::Dhl, $numero);
    }

    public function testAccepteLesLongueursLimites(): void
    {
        self::assertSame('ABCD', (new ShipmentDetails(Carrier::Ups, 'abcd'))->trackingNumber);
        self::assertSame(40, \strlen((new ShipmentDetails(Carrier::Ups, str_repeat('a', 40)))->trackingNumber));
    }

    public function testLibellesDesTransporteurs(): void
    {
        self::assertSame('bpost', Carrier::Bpost->label());
        self::assertSame('PostNL', Carrier::PostNL->label());
        self::assertSame('DHL', Carrier::Dhl->label());
        self::assertSame('UPS', Carrier::Ups->label());
        self::assertSame('Colissimo', Carrier::Colissimo->label());
        self::assertSame('Mondial Relay', Carrier::MondialRelay->label());
        self::assertSame('Autre transporteur', Carrier::Other->label());
        foreach (Carrier::cases() as $transporteur) {
            self::assertNull($transporteur->trackingUrl('ABC123'));
        }
    }
}
