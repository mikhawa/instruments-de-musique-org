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
     * Valeurs actuelles du formulaire sous son nom racine (« InstrumentFamily », « Menu »…), prêtes à être modifiées puis postées.
     *
     * @return array<string, mixed>
     */
    protected function valeursDuFormulaire(Form $form): array
    {
        $values = $form->getPhpValues();

        return $values;
    }

    /**
     * Poste un formulaire EasyAdmin avec des valeurs fusionnées sur celles de la page (jeton CSRF compris).
     *
     * @param array<string, mixed> $modifications champs à écraser ou à ajouter, sous la racine du formulaire
     */
    protected function soumettre(Form $form, string $racine, array $modifications): Crawler
    {
        $values = $this->valeursDuFormulaire($form);
        $racineValeurs = $values[$racine] ?? [];
        $values[$racine] = array_merge(\is_array($racineValeurs) ? $racineValeurs : [], $modifications);

        return $this->client->request($form->getMethod(), $form->getUri(), $values);
    }
}
