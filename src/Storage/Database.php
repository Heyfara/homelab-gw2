<?php

namespace App\Storage;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** Base SQLite de l'appli (docs/spec.md § 6), ouverte à la première utilisation. */
final class Database
{
    private ?\PDO $pdo = null;

    public function __construct(
        #[Autowire('%env(default:gw2.database_default_path:GW2_DATABASE_PATH)%')]
        private readonly string $path,
    ) {
    }

    public static function inMemory(): self
    {
        return new self(':memory:');
    }

    public function pdo(): \PDO
    {
        if (null === $this->pdo) {
            if (':memory:' !== $this->path && !is_dir($dir = \dirname($this->path)) && !mkdir($dir, 0o770, true) && !is_dir($dir)) {
                throw new \RuntimeException(\sprintf('Impossible de créer le dossier de la base : %s.', $dir));
            }
            $this->pdo = new \PDO('sqlite:'.$this->path, options: [
                \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
                \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
            ]);
            $this->pdo->exec('PRAGMA foreign_keys = ON; PRAGMA busy_timeout = 5000; PRAGMA journal_mode = WAL;');
        }

        return $this->pdo;
    }

    /**
     * @template T
     *
     * @param callable(\PDO): T $work
     *
     * @return T
     */
    public function transaction(callable $work): mixed
    {
        $pdo = $this->pdo();
        $pdo->beginTransaction();
        try {
            $result = $work($pdo);
            $pdo->commit();

            return $result;
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }
}
