<?php

declare(strict_types=1);

namespace App\Tests\Unit\Architecture;

use App\Controller\Admin\DashboardController;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * ADR 0005 : garde-fous d'architecture du back-office (expédition, stock, rôles, montants, CSRF, emails).
 */
final class AdministrationArchitectureTest extends TestCase
{
    public function testLaTransitionShipNEstUtiliseeQueParLeTransitionneurAdmin(): void
    {
        self::assertSame(['Admin/AdminOrderTransitioner.php'], CodeSource::fichiersContenant('OrderTransition::Ship'), 'Seul AdminOrderTransitioner expédie une commande.');
    }

    public function testLaTransitionPayNEstUtiliseeQueParLeGestionnaireDeResultat(): void
    {
        self::assertSame(['Payment/PaymentResultHandler.php'], CodeSource::fichiersContenant('OrderTransition::Pay'), 'Seul PaymentResultHandler paie une commande.');
    }

    public function testLaTransitionRefundEstAbsenteDeLAdministration(): void
    {
        self::assertSame([], CodeSource::fichiersContenant('OrderTransition::Refund', 'Controller/Admin'), 'Le remboursement ne se fait pas depuis un contrôleur d\'administration.');
        self::assertSame([], CodeSource::fichiersContenant('OrderTransition::Refund', 'Admin'), 'Le remboursement ne se fait pas depuis src/Admin.');
    }

    public function testAucuneTransitionPayShipOuRefundParChaineLitterale(): void
    {
        // $x->apply($commande, 'pay') ou ->transition($commande, "ship") : contournement de l'enum OrderTransition.
        $motif = '/->(?:apply|transition|can)\(\s*[^,()]+,\s*[\'"](?:pay|ship|refund)[\'"]/';

        self::assertSame([], CodeSource::fichiersCorrespondantA($motif), 'Les transitions se désignent par OrderTransition, jamais par une chaîne littérale.');
    }

    public function testRecordShipmentNEstAppeleQueParLEcouteurDeLaTransition(): void
    {
        self::assertSame(['EventSubscriber/OrderShipmentRecorder.php'], CodeSource::fichiersContenant('->recordShipment('), 'Seul OrderShipmentRecorder enregistre une expédition.');
    }

    public function testSetStockLevelNEstAppeleQueParLAjusteurDeStock(): void
    {
        self::assertSame(['Inventory/StockAdjuster.php'], CodeSource::fichiersContenant('->setStockLevel('), 'Seul StockAdjuster modifie le stock (verrou FOR UPDATE).');
    }

    public function testLesControleursAdminNEcriventNiLeStockNiLeStatut(): void
    {
        self::assertSame([], CodeSource::fichiersContenant('->setStock(', 'Controller/Admin'), 'Le stock passe par StockAdjuster.');
        self::assertSame([], CodeSource::fichiersContenant('->setStatus(', 'Controller/Admin'), 'Le statut passe par AdminOrderTransitioner.');
    }

    public function testAucunChampMonetaireSymfonyNiEasyAdmin(): void
    {
        self::assertSame([], CodeSource::fichiersContenant('MoneyField'), 'Les prix passent par EuroCentsType, jamais MoneyField.');
        self::assertSame([], CodeSource::fichiersContenant('MoneyType'), 'Les prix passent par EuroCentsType, jamais MoneyType.');
    }

    public function testAucunAttributIsCsrfTokenValid(): void
    {
        self::assertSame([], CodeSource::fichiersContenant('IsCsrfTokenValid'), 'Utiliser CsrfProtectedTrait::denyUnlessCsrfValid() (vraie 403).');
    }

    public function testChaqueControleurAdminExigeRoleAdmin(): void
    {
        $sansGarde = [];
        $nombre = 0;
        foreach ((new Finder())->files()->in(\dirname(__DIR__, 3).'/src/Controller/Admin')->name('*.php') as $fichier) {
            $classe = 'App\\Controller\\Admin\\'.$fichier->getBasename('.php');
            self::assertTrue(class_exists($classe), \sprintf('La classe %s doit exister.', $classe));
            ++$nombre;
            $garde = false;
            foreach ((new \ReflectionClass($classe))->getAttributes(IsGranted::class) as $attribut) {
                if ('ROLE_ADMIN' === $attribut->newInstance()->attribute) {
                    $garde = true;
                }
            }
            if (!$garde) {
                $sansGarde[] = $classe;
            }
        }

        self::assertGreaterThan(0, $nombre, 'Au moins un contrôleur d\'administration est attendu.');
        self::assertSame([], $sansGarde, 'Ces contrôleurs n\'ont pas #[IsGranted(\'ROLE_ADMIN\')].');
        self::assertTrue(class_exists(DashboardController::class));
    }

    public function testSetRolesNEstAppeleQueParLesServicesDeComptes(): void
    {
        $autorises = ['Entity/User.php', 'Security/AdminRoleManager.php', 'Service/UserRegistrar.php'];
        $trouves = CodeSource::fichiersContenant('->setRoles(');

        self::assertSame([], array_values(array_diff($trouves, $autorises)), 'Seuls AdminRoleManager et UserRegistrar (et l\'entité) modifient les rôles.');
    }

    public function testSeulsLesMailersDeCommandeEnvoientDesEmails(): void
    {
        $attendus = ['Mailer/OrderConfirmationMailer.php', 'Mailer/OrderShippedMailer.php'];

        self::assertSame($attendus, CodeSource::fichiersContenant('MailerInterface'), 'Seuls OrderConfirmationMailer et OrderShippedMailer injectent le mailer.');
        self::assertSame($attendus, CodeSource::fichiersContenant('TemplatedEmail'), 'Seuls OrderConfirmationMailer et OrderShippedMailer construisent un email.');
    }
}
