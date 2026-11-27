<?php

namespace App\Command;

use App\Catalog\Catalog;
use App\Catalog\CatalogImporter;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand('app:catalog:import', 'Recopie data/recipes.yaml en base, avec les noms français de l\'API GW2')]
final readonly class ImportCatalogCommand
{
    public function __construct(
        private Catalog $catalog,
        private CatalogImporter $importer,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $counts = $this->importer->import($this->catalog, 'wiki-material-promotion-oldid3203734');
        $io->success(\sprintf('%d objets et %d recettes en base.', $counts['items'], $counts['recipes']));

        return 0;
    }
}
