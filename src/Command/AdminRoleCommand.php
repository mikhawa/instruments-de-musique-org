<?php

declare(strict_types=1);

namespace App\Command;

use App\Repository\UserRepository;
use App\Security\AdminRoleChangeResult;
use App\Security\AdminRoleManager;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:utilisateur:role-admin', description: 'Attribue ou retire le rôle administrateur d\'un utilisateur')]
final class AdminRoleCommand extends Command
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly AdminRoleManager $roles,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('email', InputArgument::REQUIRED, 'Adresse e-mail de l\'utilisateur')
            ->addOption('retirer', null, InputOption::VALUE_NONE, 'Retire le rôle au lieu de l\'attribuer');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $email = mb_strtolower(trim((string) $input->getArgument('email')));

        $user = $this->users->findOneBy(['email' => $email]);
        if (null === $user) {
            $io->error('Aucun utilisateur ne correspond à cette adresse e-mail.');

            return Command::FAILURE;
        }

        $resultat = $input->getOption('retirer') ? $this->roles->revoke($user, null) : $this->roles->grant($user, null);

        switch ($resultat) {
            case AdminRoleChangeResult::Granted:
                $io->success('Le rôle administrateur a été attribué.');
                break;
            case AdminRoleChangeResult::Revoked:
                $io->success('Le rôle administrateur a été retiré.');
                break;
            case AdminRoleChangeResult::AlreadyAdmin:
                $io->note('Cet utilisateur est déjà administrateur : rien à faire.');
                break;
            case AdminRoleChangeResult::NotAdmin:
                $io->note('Cet utilisateur n\'est pas administrateur : rien à faire.');
                break;
            case AdminRoleChangeResult::LastAdmin:
                $io->error('Refusé : ce compte est le dernier administrateur.');

                return Command::FAILURE;
            case AdminRoleChangeResult::Anonymized:
                $io->error('Refusé : ce compte est anonymisé.');

                return Command::FAILURE;
            case AdminRoleChangeResult::SelfRevocation:
                $io->error('Refusé : on ne retire pas son propre rôle.');

                return Command::FAILURE;
        }

        return Command::SUCCESS;
    }
}
