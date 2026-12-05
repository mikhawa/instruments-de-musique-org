<?php

declare(strict_types=1);

// Chargeur de l'EntityManager pour phpstan/phpstan-doctrine :
// permet de vérifier le DQL et les types des repositories à partir du mapping réel.

use App\Kernel;
use Symfony\Component\Dotenv\Dotenv;

require dirname(__DIR__, 2).'/vendor/autoload.php';

(new Dotenv())->bootEnv(dirname(__DIR__, 2).'/.env');

$kernel = new Kernel($_SERVER['APP_ENV'], (bool) $_SERVER['APP_DEBUG']);
$kernel->boot();

return $kernel->getContainer()->get('doctrine')->getManager();
