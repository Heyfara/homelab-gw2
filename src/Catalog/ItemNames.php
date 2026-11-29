<?php

namespace App\Catalog;

use App\Storage\Database;

/** Noms français et icônes des objets, enregistrés par app:catalog:import. */
final class ItemNames
{
    /** @var array<int, array{name: string, icon: ?string}>|null */
    private ?array $names = null;

    public function __construct(private readonly Database $db)
    {
    }

    /** @return array{id: int, name: string, icon: ?string, tier: ?int} */
    public function describe(Item $item): array
    {
        $this->names ??= $this->db->pdo()
            ->query('SELECT id, COALESCE(name_fr, name_en) AS name, icon FROM items')
            ->fetchAll(\PDO::FETCH_UNIQUE);
        $known = $this->names[$item->id] ?? null;

        return ['id' => $item->id, 'name' => $known['name'] ?? $item->name, 'icon' => $known['icon'] ?? null, 'tier' => $item->tier];
    }
}
