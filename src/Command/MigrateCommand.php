<?php

namespace App\Command;

use App\Storage\Migrator;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand('app:db:migrate', 'Crée ou met à jour la base SQLite (migrations/*.sql)')]
final readonly class MigrateCommand
{
    public function __construct(private Migrator $migrator)
    {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $applied = $this->migrator->migrate();
        if ([] === $applied) {
            $io->success('Base déjà à jour.');
        } else {
            $io->success('Migrations appliquées : '.implode(', ', $applied).'.');
        }

        return 0;
    }
}
