<?php

declare(strict_types=1);

namespace App\Command;

use App\Gdpr\OrderAddressPurger;
use App\Gdpr\RetentionPolicy;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

#[AsCommand(name: 'app:rgpd:anonymiser-adresses-commandes', description: 'Anonymise les adresses des commandes au-delà des délais de conservation')]
final class AnonymizeOrderAddressesCommand extends Command
{
    public function __construct(
        private readonly ClockInterface $clock,
        private readonly OrderAddressPurger $purger,
        #[Autowire(param: 'app.gdpr.order_retention_years')]
        private readonly int $retentionYears,
        #[Autowire(param: 'app.gdpr.unpaid_order_retention_months')]
        private readonly int $unpaidRetentionMonths,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Affiche les nombres de commandes concernées sans rien modifier')
            ->addOption('batch-size', null, InputOption::VALUE_REQUIRED, 'Taille des lots', '100');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $batchSize = filter_var($input->getOption('batch-size'), FILTER_VALIDATE_INT);
        if (false === $batchSize || $batchSize < 1) {
            $io->error('--batch-size doit être un entier supérieur ou égal à 1.');

            return Command::INVALID;
        }

        try {
            $now = $this->clock->now();
            $paidCutoff = RetentionPolicy::paidOrdersCutoff($now, $this->retentionYears);
            $unpaidCutoff = RetentionPolicy::unpaidOrdersCutoff($now, $this->unpaidRetentionMonths);
        } catch (\InvalidArgumentException $e) {
            $io->error($e->getMessage());

            return Command::INVALID;
        }

        $io->writeln(sprintf('Commandes jamais payées : créées avant le %s (%d mois).', $unpaidCutoff->format('d/m/Y H:i'), $this->unpaidRetentionMonths));
        $io->writeln(sprintf('Toutes les commandes : créées avant le %s (%d ans).', $paidCutoff->format('d/m/Y H:i'), $this->retentionYears));

        if ((bool) $input->getOption('dry-run')) {
            $nombres = $this->purger->countEligible($paidCutoff, $unpaidCutoff);
            $io->success(sprintf(
                'Simulation : %d commande(s) jamais payée(s) et %d commande(s) au total seraient anonymisées.',
                $nombres['unpaid'],
                $nombres['all'],
            ));

            return Command::SUCCESS;
        }

        // Ordre imposé : les commandes non payées (annulées au besoin) d'abord, puis le délai légal.
        $nonPayees = $this->purger->purgeUnpaid($unpaidCutoff, $batchSize);
        $toutes = $this->purger->purgeAll($paidCutoff, $batchSize);
        $io->success(sprintf('%d commande(s) jamais payée(s) et %d autre(s) commande(s) anonymisée(s).', $nonPayees, $toutes));

        return Command::SUCCESS;
    }
}
