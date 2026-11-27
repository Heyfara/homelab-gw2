<?php

namespace App\Tests\Storage;

use App\Catalog\Catalog;
use App\Catalog\CatalogImporter;
use App\Catalog\CatalogLoader;
use App\Gw2\Gw2Api;
use App\Storage\Database;
use App\Storage\Migrator;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;

/** Base en mémoire, migrée, avec le catalogue du dépôt (noms anglais seulement). */
final class TestDatabase
{
    public static function catalog(): Catalog
    {
        return (new CatalogLoader())->load(\dirname(__DIR__, 2).'/data/recipes.yaml');
    }

    public static function withCatalog(): Database
    {
        $db = Database::inMemory();
        (new Migrator($db, \dirname(__DIR__, 2).'/migrations'))->migrate();
        (new CatalogImporter($db, new Gw2Api(new MockHttpClient(new JsonMockResponse([]), 'https://api.guildwars2.com'))))
            ->import(self::catalog(), 'test');

        return $db;
    }

    /** @param list<int> $quantities une observation par quantité */
    public static function observe(Database $db, string $recipeId, array $quantities, int $promotions = 1, string $source = 'test'): void
    {
        $insert = $db->pdo()->prepare('INSERT INTO observations (recipe_id, promotions, quantity_total, observed_at, source) VALUES (?, ?, ?, ?, ?)');
        foreach ($quantities as $quantity) {
            $insert->execute([$recipeId, $promotions, $quantity, '2026-11-27T12:00:00', $source]);
        }
    }
}
