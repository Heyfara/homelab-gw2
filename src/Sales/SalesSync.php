<?php

namespace App\Sales;

use App\Catalog\Catalog;
use App\Gw2\Gw2Api;
use App\Storage\Database;

/**
 * Relève les ventes réelles d'un compte au comptoir (docs/spec.md § 9) :
 * /v2/commerce/transactions/history/sells, 90 derniers jours, les plus
 * récentes d'abord. Seuls les objets du catalogue sont gardés. Dédoublonnage
 * par l'id de transaction ; on s'arrête à la première page qui contient une
 * vente déjà connue, la suite l'est aussi. L'historique reste en base au-delà
 * des 90 jours de l'API.
 */
final readonly class SalesSync
{
    public const string PATH = '/v2/commerce/transactions/history/sells';

    public function __construct(
        private Gw2Api $api,
        private Catalog $catalog,
        private Database $db,
        private int $pageSize = Gw2Api::PAGE,
    ) {
    }

    /** @return int ventes ajoutées */
    public function sync(string $profile, #[\SensitiveParameter] string $key): int
    {
        $pdo = $this->db->pdo();
        $known = $pdo->prepare('SELECT 1 FROM sales WHERE id = ?');
        $insert = $pdo->prepare('INSERT OR IGNORE INTO sales (id, profile, item_id, quantity, price, created, purchased) VALUES (?, ?, ?, ?, ?, ?, ?)');
        $added = 0;

        foreach ($this->api->authenticatedPages(self::PATH, $key, $this->pageSize) as $page) {
            $seen = false;
            $this->db->transaction(function () use ($page, $profile, $known, $insert, &$added, &$seen): void {
                foreach ($page as $sale) {
                    $known->execute([(int) $sale['id']]);
                    if (false !== $known->fetchColumn()) {
                        $seen = true;
                        continue;
                    }
                    if (!$this->catalog->hasItem((int) $sale['item_id'])) {
                        continue;
                    }
                    $insert->execute([(int) $sale['id'], $profile, (int) $sale['item_id'], (int) $sale['quantity'], (int) $sale['price'], (string) $sale['created'], (string) $sale['purchased']]);
                    $added += $insert->rowCount();
                }
            });
            if ($seen) {
                break;
            }
        }

        return $added;
    }
}
