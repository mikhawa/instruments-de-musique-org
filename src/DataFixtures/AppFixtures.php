<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\Story\DemoStory;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;

/**
 * Point d'entrée de `doctrine:fixtures:load -n` : délègue à la story Foundry de démo, partagée avec les tests.
 */
final class AppFixtures extends Fixture
{
    public function load(ObjectManager $manager): void
    {
        DemoStory::load();
    }
}
