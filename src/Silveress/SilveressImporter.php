<?php

namespace App\Silveress;

use App\Storage\Database;

/**
 * Enregistre les réponses du sondage dans `observations` (source
 * silveress-2014, une promotion par réponse). Relançable : une réponse déjà
 * présente (même fichier:ligne) est ignorée.
 */
final readonly class SilveressImporter
{
    public const string SOURCE = 'silveress-2014';

    public function __construct(private Database $db)
    {
    }

    /**
     * @param list<Measurement> $measurements
     *
     * @return int réponses ajoutées
     */
    public function import(array $measurements): int
    {
        if (0 === (int) $this->db->pdo()->query('SELECT COUNT(*) FROM recipes')->fetchColumn()) {
            throw new \RuntimeException('Aucune recette en base : lancer d\'abord app:catalog:import.');
        }

        return $this->db->transaction(static function (\PDO $pdo) use ($measurements): int {
            $insert = $pdo->prepare(<<<'SQL'
                INSERT OR IGNORE INTO observations (recipe_id, profile, promotions, quantity_total, observed_at, source, source_ref)
                VALUES (?, NULL, 1, ?, ?, ?, ?)
                SQL);
            $added = 0;
            foreach ($measurements as $m) {
                $insert->execute([$m->recipeId, $m->quantity, $m->observedAt, self::SOURCE, $m->sourceRef]);
                $added += $insert->rowCount();
            }

            return $added;
        });
    }
}
