<?php

namespace App\Command;

use App\Catalog\Catalog;
use App\Silveress\SilveressImporter;
use App\Silveress\SilveressParser;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

#[AsCommand('app:silveress:import', 'Importe les rendements du sondage de Silveress (data/sources/silveress-*.csv)')]
final readonly class ImportSilveressCommand
{
    public function __construct(
        private Catalog $catalog,
        private SilveressImporter $importer,
        #[Autowire('%kernel.project_dir%/data/sources')]
        private string $sources,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $parser = new SilveressParser($this->catalog);
        $results = [
            $parser->parseCommon($this->sources.'/silveress-common.csv'),
            $parser->parseFine($this->sources.'/silveress-fine.csv'),
        ];
        $measurements = array_merge(...array_map(static fn ($r) => $r->measurements, $results));
        $rejections = array_merge(...array_map(static fn ($r) => $r->rejections, $results));

        $groups = [];
        foreach ($measurements as $m) {
            $group = $this->catalog->recipe($m->recipeId)->yieldGroup();
            $groups[$group] = ($groups[$group] ?? 0) + 1;
        }
        ksort($groups);
        $io->table(['Groupe', 'Réponses'], array_map(null, array_keys($groups), array_values($groups)));

        if ([] !== $rejections) {
            $io->section(\sprintf('%d réponses écartées', \count($rejections)));
            $io->table(['Ligne', 'Raison'], array_map(null, array_keys($rejections), array_values($rejections)));
        }

        $added = $this->importer->import($measurements);
        $io->success(\sprintf('%d réponses lues, %d ajoutées%s.', \count($measurements), $added, $added < \count($measurements) ? ', les autres étaient déjà en base' : ''));

        return 0;
    }
}
