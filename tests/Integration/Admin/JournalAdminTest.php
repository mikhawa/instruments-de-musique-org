<?php

declare(strict_types=1);

namespace App\Tests\Integration\Admin;

use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Gdpr\AccountAnonymizer;
use App\Inventory\StockAdjuster;
use App\Order\OrderWorkflow;
use App\Repository\OrderRepository;
use App\Repository\ProductRepository;
use App\Repository\UserRepository;
use App\Security\AdminRoleManager;
use App\Tests\Support\IntegrationTestCase;
use Doctrine\ORM\EntityManagerInterface;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use Psr\Clock\ClockInterface;

/**
 * Traçabilité des actions d'administration : acteur présent dans le contexte, jamais d'adresse e-mail.
 */
final class JournalAdminTest extends IntegrationTestCase
{
    private TestHandler $journal;
    private Logger $logger;

    protected function setUp(): void
    {
        parent::setUp();
        $this->journal = new TestHandler();
        $this->logger = new Logger('admin', [$this->journal]);
    }

    /**
     * @return array<string, mixed>
     */
    private function dernierContexte(): array
    {
        $enregistrements = $this->journal->getRecords();
        self::assertCount(1, $enregistrements, 'Un seul message d\'information est attendu.');
        $contexte = $enregistrements[0]->context;
        self::assertStringNotContainsString('@', (string) json_encode($contexte), 'Aucune adresse e-mail dans le contexte.');

        return $contexte;
    }

    public function testAttributionDuRoleJournaliseLActeur(): void
    {
        $manager = new AdminRoleManager(self::getContainer()->get(UserRepository::class), self::getContainer()->get(EntityManagerInterface::class), $this->logger);
        $cible = UserFactory::createOne();
        $acteur = UserFactory::createOne(['roles' => ['ROLE_ADMIN']]);

        $manager->grant($cible, $acteur);

        $contexte = $this->dernierContexte();
        self::assertSame($cible->getId()->toRfc4122(), $contexte['user']);
        self::assertSame($acteur->getId()->toRfc4122(), $contexte['actor']);
    }

    public function testAttributionParLaConsoleJournaliseConsole(): void
    {
        $manager = new AdminRoleManager(self::getContainer()->get(UserRepository::class), self::getContainer()->get(EntityManagerInterface::class), $this->logger);

        $manager->grant(UserFactory::createOne(), null);

        self::assertSame('console', $this->dernierContexte()['actor']);
    }

    public function testAjustementDeStockJournaliseLAdministrateur(): void
    {
        $ajusteur = new StockAdjuster(self::getContainer()->get(ProductRepository::class), self::getContainer()->get(EntityManagerInterface::class), $this->logger);
        $produit = ProductFactory::createOne(['stock' => 10]);
        $admin = UserFactory::createOne(['roles' => ['ROLE_ADMIN']]);

        $ajusteur->adjust((string) $produit->getSlug(), 10, 12, $admin);

        $contexte = $this->dernierContexte();
        self::assertSame($admin->getId()->toRfc4122(), $contexte['admin']);
        self::assertSame(12, $contexte['newStock']);
    }

    public function testAnonymisationParUnAdministrateurEstJournalisee(): void
    {
        $anonymiseur = $this->anonymiseur();
        $cible = UserFactory::createOne(['email' => 'cible@example.test']);
        $acteur = UserFactory::createOne(['roles' => ['ROLE_ADMIN']]);

        $anonymiseur->anonymize($cible, $acteur);

        $contexte = $this->dernierContexte();
        self::assertSame($cible->getId()->toRfc4122(), $contexte['user']);
        self::assertSame($acteur->getId()->toRfc4122(), $contexte['actor']);
    }

    public function testAnonymisationParLeTitulaireNEstPasJournaliseeSurLeCanalAdmin(): void
    {
        $this->anonymiseur()->anonymize(UserFactory::createOne());

        self::assertSame([], $this->journal->getRecords());
    }

    private function anonymiseur(): AccountAnonymizer
    {
        return new AccountAnonymizer(
            self::getContainer()->get(EntityManagerInterface::class),
            self::getContainer()->get(OrderRepository::class),
            self::getContainer()->get(OrderWorkflow::class),
            self::getContainer()->get(ClockInterface::class),
            $this->logger,
        );
    }
}
