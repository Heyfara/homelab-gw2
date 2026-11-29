<?php

namespace App\Sales;

use App\Market\Fees;
use App\Storage\Database;

/**
 * Ventes réelles d'un profil, par matériau (docs/spec.md § 9). Le net est
 * calculé par exemplaire avec les taxes du comptoir (Fees), comme partout
 * dans l'appli.
 */
final readonly class SalesRepository
{
    public const int RECENT = 20;

    public function __construct(private Database $db)
    {
    }

    /**
     * @return array{
     *     totals: array{count: int, quantity: int, gross: int, net: int},
     *     sales: list<array{id: int, quantity: int, price: int, net: int, purchased: string}>
     * }
     */
    public function summary(string $profile, int $itemId): array
    {
        $statement = $this->db->pdo()->prepare('SELECT id, quantity, price, purchased FROM sales WHERE profile = ? AND item_id = ? ORDER BY purchased DESC, id DESC');
        $statement->execute([$profile, $itemId]);

        $totals = ['count' => 0, 'quantity' => 0, 'gross' => 0, 'net' => 0];
        $sales = [];
        foreach ($statement->fetchAll() as $row) {
            $sale = [
                'id' => (int) $row['id'],
                'quantity' => (int) $row['quantity'],
                'price' => (int) $row['price'],
                'net' => (int) $row['quantity'] * Fees::net((int) $row['price']),
                'purchased' => (string) $row['purchased'],
            ];
            ++$totals['count'];
            $totals['quantity'] += $sale['quantity'];
            $totals['gross'] += $sale['quantity'] * $sale['price'];
            $totals['net'] += $sale['net'];
            if (\count($sales) < self::RECENT) {
                $sales[] = $sale;
            }
        }

        return ['totals' => $totals, 'sales' => $sales];
    }

    public function markSynced(string $profile, string $now): void
    {
        $this->db->pdo()->prepare('INSERT INTO profiles_settings (profile, sales_synced_at) VALUES (?, ?) ON CONFLICT (profile) DO UPDATE SET sales_synced_at = excluded.sales_synced_at')
            ->execute([$profile, $now]);
    }

    public function syncedAt(string $profile): ?string
    {
        $statement = $this->db->pdo()->prepare('SELECT sales_synced_at FROM profiles_settings WHERE profile = ?');
        $statement->execute([$profile]);

        return ((string) $statement->fetchColumn()) ?: null;
    }
}
