<?php

namespace App\Storage;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Applique les fichiers migrations/NNNN_nom.sql pas encore passés, dans
 * l'ordre, chacun dans sa transaction (le DDL de SQLite est transactionnel).
 */
final readonly class Migrator
{
    public function __construct(
        private Database $db,
        #[Autowire('%kernel.project_dir%/migrations')]
        private string $dir,
    ) {
    }

    /** @return list<string> migrations appliquées par cet appel */
    public function migrate(): array
    {
        $pdo = $this->db->pdo();
        $pdo->exec('CREATE TABLE IF NOT EXISTS migrations (version TEXT PRIMARY KEY, applied_at TEXT NOT NULL)');
        $done = $pdo->query('SELECT version FROM migrations')->fetchAll(\PDO::FETCH_COLUMN);

        $files = glob($this->dir.'/*.sql') ?: [];
        sort($files);

        $applied = [];
        foreach ($files as $file) {
            $version = basename($file, '.sql');
            if (\in_array($version, $done, true)) {
                continue;
            }
            try {
                $this->db->transaction(static function (\PDO $pdo) use ($file, $version): void {
                    $pdo->exec((string) file_get_contents($file));
                    $pdo->prepare('INSERT INTO migrations (version, applied_at) VALUES (?, ?)')
                        ->execute([$version, gmdate('c')]);
                });
            } catch (\PDOException $e) {
                throw new \RuntimeException(\sprintf('Migration %s en échec : %s', $version, $e->getMessage()), previous: $e);
            }
            $applied[] = $version;
        }

        return $applied;
    }
}
