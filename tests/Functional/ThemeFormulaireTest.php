<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Thème de formulaire unique (étape 12, lot 4) : accessibilité des champs en erreur.
 */
final class ThemeFormulaireTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    public function testChampEnErreurPorteAriaInvalidEtAriaDescribedbyVersLeMessage(): void
    {
        $client = static::createClient();
        $client->request('GET', '/inscription');
        $client->submitForm('S\'inscrire', [
            'registration_form[email]' => 'pas-un-email',
            'registration_form[firstName]' => 'Bob',
            'registration_form[lastName]' => 'Dupont',
            'registration_form[plainPassword][first]' => 'court',
            'registration_form[plainPassword][second]' => 'court',
        ]);

        self::assertResponseStatusCodeSame(422);

        $champ = $client->getCrawler()->filter('input[name="registration_form[email]"]');
        self::assertCount(1, $champ);
        self::assertSame('true', $champ->attr('aria-invalid'));

        $reference = $champ->attr('aria-describedby');
        self::assertNotNull($reference, 'Le champ en erreur référence son message.');
        foreach (explode(' ', $reference) as $id) {
            $message = $client->getCrawler()->filter('[id="'.$id.'"]');
            self::assertCount(1, $message, sprintf('L\'élément « %s » existe une seule fois.', $id));
            self::assertNotSame('', trim($message->text()));
        }
        self::assertSelectorExists('.form-row-invalid .form-errors');
    }

    public function testChampValideSansAriaInvalidEtRequisSignaleEnTexte(): void
    {
        $client = static::createClient();
        $client->request('GET', '/inscription');

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('input[aria-invalid]');
        self::assertSelectorTextContains('.form-row label[for="registration_form_email"] .form-required', 'obligatoire');
    }
}
