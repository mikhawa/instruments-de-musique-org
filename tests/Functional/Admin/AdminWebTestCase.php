<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Entity\User;
use App\Tests\Support\CommandeWebTestCase;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Form;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Base des tests du back-office EasyAdmin 5 : administrateur connecté, URL par routes nommées, soumission de formulaires.
 */
abstract class AdminWebTestCase extends CommandeWebTestCase
{
    protected function connecterAdmin(): User
    {
        return $this->connecter(null, ['ROLE_ADMIN']);
    }

    /**
     * URL d'une route EasyAdmin (ex. « admin_familles_index »), telle qu'exposée par le routeur.
     *
     * @param array<string, mixed> $params
     */
    protected function urlAdmin(string $route, array $params = []): string
    {
        return self::getContainer()->get(UrlGeneratorInterface::class)->generate($route, $params);
    }

    protected function em(): EntityManagerInterface
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return $em;
    }

    /**
     * Le formulaire principal de la page (celui qui contient un bouton d'enregistrement).
     */
    protected function formulaire(Crawler $crawler): Form
    {
        return $crawler->filter('form[name]')->first()->form();
    }

    /**
     * Noms (sans préfixe) des champs du formulaire, ex. « slug », « name ».
     *
     * @return list<string>
     */
    protected function champsDuFormulaire(Form $form): array
    {
        $noms = [];
        foreach (array_keys($form->getPhpValues()) as $nom) {
            $noms[] = (string) $nom;
        }
        $racine = $noms[0] ?? '';
        $values = $form->getPhpValues()[$racine] ?? [];

        return array_map('strval', array_keys(\is_array($values) ? $values : []));
    }
}
