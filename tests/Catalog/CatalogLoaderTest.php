<?php

namespace App\Tests\Catalog;

use App\Catalog\Catalog;
use App\Catalog\CatalogLoader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CatalogLoaderTest extends TestCase
{
    private const string VALID = <<<'YAML'
        bound:
          Stone: 1
        families:
          foo:
            category: common
            items:
              Foo A: { id: 10, tier: 1 }
              Foo B: { id: 11, tier: 2 }
            recipes:
              - output: Foo B
                minimum: 40
                ingredients: { Foo A: 250, Foo B: 1, Stone: 2 }
        YAML;

    public function testLitObjetsEtRecettes(): void
    {
        $catalog = (new CatalogLoader())->parse(self::VALID);

        $stone = $catalog->item(1);
        self::assertTrue($stone->bound);
        self::assertNull($stone->tier);

        $b = $catalog->item(11);
        self::assertSame('Foo B', $b->name);
        self::assertSame('foo', $b->family);
        self::assertSame('common', $b->category);
        self::assertSame(2, $b->tier);
        self::assertFalse($b->bound);

        $recipe = $catalog->recipe('foo-a-to-foo-b');
        self::assertSame($b, $recipe->output);
        self::assertSame(10, $recipe->input->id);
        self::assertSame(250, $recipe->inputQuantity);
        self::assertSame(1, $recipe->tierFrom);
        self::assertSame('common', $recipe->category);
        self::assertSame(40, $recipe->minimum);
        self::assertSame([10 => 250, 11 => 1, 1 => 2], $recipe->quantities());
    }

    public function testRetrouveLesRecettesQuiConsommentUnObjet(): void
    {
        $catalog = (new CatalogLoader())->parse(self::VALID);

        self::assertSame(['foo-a-to-foo-b'], array_map(static fn ($r) => $r->id, $catalog->recipesFrom(10)));
        self::assertSame([], $catalog->recipesFrom(11));
    }

    /** @return iterable<string, array{string, string}> */
    public static function fichiersInvalides(): iterable
    {
        yield 'objet inconnu' => [
            str_replace('Stone: 2', 'Pierre: 2', self::VALID),
            '« Pierre »',
        ];
        yield 'id en double' => [
            str_replace('id: 11', 'id: 10', self::VALID),
            'id 10',
        ];
        yield 'catégorie inconnue' => [
            str_replace('category: common', 'category: rare', self::VALID),
            'catégorie',
        ];
        yield 'produit absent des ingrédients' => [
            str_replace('Foo B: 1, ', '', self::VALID),
            'Foo B',
        ];
        yield 'sans matériau de départ' => [
            str_replace('Foo A: 250, ', '', self::VALID),
            'matériau de départ',
        ];
        yield 'minimum manquant' => [
            str_replace("        minimum: 40\n", '', self::VALID),
            'minimum',
        ];
    }

    #[DataProvider('fichiersInvalides')]
    public function testRefuseUnFichierIncoherent(string $yaml, string $message): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        (new CatalogLoader())->parse($yaml);
    }

    public function testFichierDuDepot(): void
    {
        $catalog = (new CatalogLoader())->load(\dirname(__DIR__, 2).'/data/recipes.yaml');

        self::assertCount(84, $catalog->recipes());
        self::assertCount(103, $catalog->items());
        self::assertCount(16, array_unique(array_map(static fn ($i) => $i->family, array_filter($catalog->items(), static fn ($i) => !$i->bound))));

        // Deux variantes pour le minerai de platine et pour le lingot de mithril.
        self::assertSame(20, $catalog->recipe('iron-ore-to-platinum-ore')->minimum);
        self::assertSame(3, $catalog->recipe('iron-ore-to-platinum-ore')->tierFrom);
        self::assertSame(40, $catalog->recipe('gold-ore-to-platinum-ore')->minimum);
        self::assertSame(4, $catalog->recipe('darksteel-ingot-to-mithril-ingot')->tierFrom);
        self::assertSame(4, $catalog->recipe('platinum-ingot-to-mithril-ingot')->tierFrom);

        $bone = $catalog->recipe('large-bone-to-ancient-bone');
        self::assertSame('fine', $bone->category);
        self::assertSame(5, $bone->tierFrom);
        self::assertSame(50, $bone->inputQuantity);
        self::assertSame(5, $bone->minimum);
        self::assertSame([24341 => 50, 24358 => 1, 24277 => 5, 20796 => 5], $bone->quantities());
    }

    public function testGroupesDeRendementDuFichier(): void
    {
        $catalog = (new CatalogLoader())->load(\dirname(__DIR__, 2).'/data/recipes.yaml');

        $groups = [];
        foreach ($catalog->recipes() as $recipe) {
            $groups[$recipe->yieldGroup()][] = $recipe->id;
        }
        $counts = array_map(count(...), $groups);
        ksort($counts);

        // docs/spec.md § 3 : quantité de départ × minimum garanti.
        self::assertSame(['250x10' => 8, '250x20' => 1, '250x40' => 39, '250x6' => 1, '50x5' => 7, '50x6' => 2, '50x7' => 26], $counts);
        self::assertSame(['iron-ore-to-platinum-ore'], $groups['250x20']);
        self::assertSame(['large-scale', 'vial-of-potent-blood'], array_map(static fn (string $id): string => explode('-to-', $id)[1], $groups['50x6']));
    }
}
