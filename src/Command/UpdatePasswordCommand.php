<?php

namespace App\Command;

use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/** Fabrique la ligne à copier dans .env.local pour protéger le panel de mise à jour (/admin/mise-a-jour). */
#[AsCommand(name: 'app:update:password', description: 'Génère le mot de passe du panel de mise à jour (à coller dans .env.local)')]
final class UpdatePasswordCommand
{
    public function __invoke(SymfonyStyle $io, #[Argument(description: 'Mot de passe (sinon il est demandé, sans s\'afficher)')] ?string $password = null): int
    {
        $password ??= $io->askHidden('Mot de passe du panel de mise à jour (10 caractères minimum)');
        if (null === $password || mb_strlen($password) < 10) {
            $io->error('Le mot de passe doit faire au moins 10 caractères.');

            return Command::FAILURE;
        }

        $io->writeln('Ajoute cette ligne dans le fichier .env.local du serveur (pas dans .env, qui est publié sur GitHub) :');
        $io->newLine();
        // Entre apostrophes : les « $ » du hash ne doivent pas être interprétés par le chargeur de .env.
        $io->writeln(\sprintf("UPDATE_ADMIN_PASSWORD_HASH='%s'", password_hash($password, \PASSWORD_DEFAULT)));
        $io->newLine();
        $io->writeln('Puis vide le cache : php bin/console cache:clear');

        return Command::SUCCESS;
    }
}
