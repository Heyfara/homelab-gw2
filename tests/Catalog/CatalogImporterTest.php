<?php

namespace App\Tests\Catalog;

use App\Catalog\CatalogImporter;
use App\Catalog\CatalogLoader;
use App\Gw2\Gw2Api;
use App\Storage\Database;
use App\Storage\Migrator;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;

final class CatalogImporterTest extends TestCase
{
    private const string YAML = <<<'YAML'
        bound:
          Stone: 1
        families:
          foo:
            category: fine
            items:
              Foo A: { id: 10, tier: 1 }
              Foo B: { id: 11, tier: 2 }
            recipes:
              - output: Foo B
                minimum: 7
                ingredients: { Foo A: 50, Foo B: 1, Stone: 2 }
        YAML;

    public function testEnregistreObjetsRecettesEtNomsFrancais(): void
    {
        $db = Database::inMemory();
        (new Migrator($db, \dirname(__DIR__, 2).'/migrations'))->migrate();
        $importer = new CatalogImporter($db, new Gw2Api(self::api()));
        $catalog = (new CatalogLoader())->parse(self::YAML);

        self::assertSame(['items' => 3, 'recipes' => 1], $importer->import($catalog, 'test.yaml'));
        // Relancer ne duplique rien.
        self::assertSame(['items' => 3, 'recipes' => 1], $importer->import($catalog, 'test.yaml'));

        $pdo = $db->pdo();
        self::assertSame(
            ['id' => 11, 'name_en' => 'Foo B', 'name_fr' => 'Fou B', 'icon' => 'https://render/11.png', 'family' => 'foo', 'category' => 'fine', 'tier' => 2, 'bound' => 0],
            $pdo->query('SELECT * FROM items WHERE id = 11')->fetch(),
        );
        self::assertSame(1, $pdo->query('SELECT bound FROM items WHERE id = 1')->fetchColumn());
        self::assertSame(
            ['id' => 'foo-a-to-foo-b', 'output_item_id' => 11, 'input_item_id' => 10, 'input_quantity' => 50, 'minimum' => 7, 'category' => 'fine', 'tier_from' => 1, 'yield_group' => '50x7', 'source_ref' => 'test.yaml'],
            $pdo->query('SELECT * FROM recipes')->fetch(),
        );
        self::assertSame(
            [[10, 50, 0], [11, 1, 1], [1, 2, 2]],
            $pdo->query('SELECT item_id, quantity, position FROM recipe_ingredients ORDER BY position')->fetchAll(\PDO::FETCH_NUM),
        );
    }

    private static function api(): MockHttpClient
    {
        $names = [1 => 'Pierre', 10 => 'Fou A', 11 => 'Fou B'];

        return new MockHttpClient(static function (string $method, string $url) use ($names): JsonMockResponse {
            parse_str((string) parse_url($url, \PHP_URL_QUERY), $query);

            return new JsonMockResponse(array_map(
                static fn (string $id): array => ['id' => (int) $id, 'name' => $names[(int) $id], 'icon' => 'https://render/'.$id.'.png'],
                explode(',', $query['ids']),
            ));
        }, 'https://api.guildwars2.com');
    }
}
