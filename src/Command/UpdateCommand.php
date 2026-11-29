<?php

namespace App\Command;

use App\Service\Updater;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Met le site à jour depuis le dépôt GitHub. Lancée par le panel /admin/mise-a-jour (processus détaché),
 * mais utilisable à la main : `php bin/console app:update`.
 */
#[AsCommand(name: 'app:update', description: 'Met le site à jour depuis le dépôt GitHub (code, dépendances, base de données, assets, cache)')]
final class UpdateCommand
{
    public function __construct(private readonly Updater $updater)
    {
    }

    public function __invoke(SymfonyStyle $io, #[Option(description: 'Uniquement la partie git (sans composer, migrations, assets ni cache)')] bool $gitOnly = false): int
    {
        $ok = $this->updater->run(static fn (string $line) => $io->writeln($line), !$gitOnly);

        return $ok ? Command::SUCCESS : Command::FAILURE;
    }
}
