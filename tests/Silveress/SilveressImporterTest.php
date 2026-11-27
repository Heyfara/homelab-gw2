<?php

namespace App\Tests\Silveress;

use App\Silveress\Measurement;
use App\Silveress\SilveressImporter;
use App\Storage\Database;
use App\Storage\Migrator;
use App\Tests\Storage\TestDatabase;
use PHPUnit\Framework\TestCase;

final class SilveressImporterTest extends TestCase
{
    public function testEnregistreLesMesuresUneSeuleFois(): void
    {
        $db = TestDatabase::withCatalog();
        $importer = new SilveressImporter($db);
        $measurements = [
            new Measurement('green-wood-plank-to-soft-wood-plank', 75, '2014-06-14T12:24:12', 'common.csv:2'),
            new Measurement('large-bone-to-ancient-bone', 6, '2014-06-21T04:46:00', 'fine.csv:4'),
        ];

        self::assertSame(2, $importer->import($measurements));
        self::assertSame(0, $importer->import($measurements));

        self::assertSame(
            ['recipe_id' => 'green-wood-plank-to-soft-wood-plank', 'profile' => null, 'promotions' => 1, 'quantity_total' => 75,
                'observed_at' => '2014-06-14T12:24:12', 'source' => 'silveress-2014', 'source_ref' => 'common.csv:2'],
            $db->pdo()->query('SELECT recipe_id, profile, promotions, quantity_total, observed_at, source, source_ref FROM observations ORDER BY id')->fetch(),
        );
    }

    public function testExigeLeCatalogueEnBase(): void
    {
        $db = Database::inMemory();
        (new Migrator($db, \dirname(__DIR__, 2).'/migrations'))->migrate();

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('app:catalog:import');

        (new SilveressImporter($db))->import([new Measurement('jute-scrap-to-wool-scrap', 60, '2014-06-14T12:24:12', 'common.csv:2')]);
    }
}
