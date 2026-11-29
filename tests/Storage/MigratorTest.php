<?php

namespace App\Tests\Storage;

use App\Storage\Database;
use App\Storage\Migrator;
use PHPUnit\Framework\TestCase;

final class MigratorTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().'/gw2-migrations-'.bin2hex(random_bytes(4));
        mkdir($this->dir);
        file_put_contents($this->dir.'/0001_a.sql', 'CREATE TABLE a (id INTEGER PRIMARY KEY);');
        file_put_contents($this->dir.'/0002_b.sql', "CREATE TABLE b (id INTEGER PRIMARY KEY);\nINSERT INTO b VALUES (1);");
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob($this->dir.'/*') ?: []);
        rmdir($this->dir);
    }

    public function testAppliqueLesMigrationsDansLOrdreUneSeuleFois(): void
    {
        $db = Database::inMemory();
        $migrator = new Migrator($db, $this->dir);

        self::assertSame(['0001_a', '0002_b'], $migrator->migrate());
        self::assertSame([], $migrator->migrate());
        self::assertSame(1, (int) $db->pdo()->query('SELECT COUNT(*) FROM b')->fetchColumn());
    }

    public function testUneMigrationEnEchecNeLaisseRienAMoitie(): void
    {
        file_put_contents($this->dir.'/0003_c.sql', "CREATE TABLE c (id INTEGER);\nCECI N'EST PAS DU SQL;");
        $db = Database::inMemory();
        $migrator = new Migrator($db, $this->dir);

        try {
            $migrator->migrate();
            self::fail('Exception attendue');
        } catch (\RuntimeException $e) {
            self::assertStringContainsString('0003_c', $e->getMessage());
        }

        $tables = $db->pdo()->query("SELECT name FROM sqlite_master WHERE type = 'table' ORDER BY name")->fetchAll(\PDO::FETCH_COLUMN);
        self::assertNotContains('c', $tables);
        self::assertSame(['0001_a', '0002_b'], $db->pdo()->query('SELECT version FROM migrations ORDER BY version')->fetchAll(\PDO::FETCH_COLUMN));
    }

    public function testLesMigrationsDuDepotPassent(): void
    {
        $db = Database::inMemory();
        (new Migrator($db, \dirname(__DIR__, 2).'/migrations'))->migrate();

        $tables = $db->pdo()->query("SELECT name FROM sqlite_master WHERE type = 'table' ORDER BY name")->fetchAll(\PDO::FETCH_COLUMN);
        foreach (['items', 'recipes', 'recipe_ingredients', 'observations', 'observation_prices', 'sales', 'profiles_settings'] as $table) {
            self::assertContains($table, $tables);
        }
        self::assertSame(1, (int) $db->pdo()->query('PRAGMA foreign_keys')->fetchColumn());
    }
}
