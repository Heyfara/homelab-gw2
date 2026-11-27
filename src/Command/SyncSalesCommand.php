<?php

namespace App\Command;

use App\Gw2\InvalidApiKeyException;
use App\Profile\ApiKeyVault;
use App\Profile\Profiles;
use App\Sales\SalesRepository;
use App\Sales\SalesSync;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;

/**
 * Relevé des ventes réelles de chaque profil (docs/spec.md § 9), lancé toutes
 * les heures par Dagu. Un profil en échec n'empêche pas les autres ; le code
 * de sortie est alors 1, pour l'alerte.
 */
#[AsCommand('app:sales:sync', 'Relève les ventes au comptoir de chaque profil qui a une clé GW2')]
final readonly class SyncSalesCommand
{
    public function __construct(
        private Profiles $profiles,
        private ApiKeyVault $vault,
        private SalesSync $sync,
        private SalesRepository $sales,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $rows = [];
        $failed = false;
        foreach ($this->profiles->all() as $profile) {
            $key = $this->vault->get($profile->slug);
            $permissions = $this->vault->describe($profile->slug)['permissions'] ?? [];
            if (null === $key) {
                $rows[] = [$profile->name, 'pas de clé'];
                continue;
            }
            if (!\in_array('tradingpost', $permissions, true)) {
                $rows[] = [$profile->name, 'clé sans droit tradingpost'];
                continue;
            }
            try {
                $added = $this->sync->sync($profile->slug, $key);
                $this->sales->markSynced($profile->slug, $this->clock->now()->format(\DATE_ATOM));
                $rows[] = [$profile->name, \sprintf('%d vente%s ajoutée%2$s', $added, $added > 1 ? 's' : '')];
            } catch (InvalidApiKeyException|\RuntimeException|ExceptionInterface $e) {
                $failed = true;
                $rows[] = [$profile->name, 'échec : '.$e->getMessage()];
            }
        }

        $io->table(['Profil', 'Ventes'], $rows);
        if ($failed) {
            $io->error('Relevé incomplet.');

            return Command::FAILURE;
        }
        $io->success('Ventes relevées.');

        return Command::SUCCESS;
    }
}
