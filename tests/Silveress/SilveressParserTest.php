<?php

namespace App\Tests\Silveress;

use App\Catalog\Catalog;
use App\Catalog\CatalogLoader;
use App\Silveress\Measurement;
use App\Silveress\SilveressParser;
use PHPUnit\Framework\TestCase;

final class SilveressParserTest extends TestCase
{
    private static Catalog $catalog;
    private string $dir;

    public static function setUpBeforeClass(): void
    {
        self::$catalog = (new CatalogLoader())->load(\dirname(__DIR__, 2).'/data/recipes.yaml');
    }

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().'/gw2-silveress-'.bin2hex(random_bytes(4));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob($this->dir.'/*') ?: []);
        rmdir($this->dir);
    }

    public function testLitLesDeuxBlocsDuFichierCommon(): void
    {
        $file = $this->csv('common.csv', 34, [
            [0 => '14/06/2014 12:24:12', 1 => 'Plank', 9 => '75', 12 => 'Tier 1- Tier 2'],
            // Premières réponses, sans palier : libellés du palier 1.
            [0 => '15/06/2014 08:00:00', 1 => 'Jude Scrap', 2 => '61'],
            [0 => '15/06/2014 08:01:00', 1 => 'Leather Strap', 3 => '90'],
            [0 => '15/06/2014 08:02:00', 1 => 'Log', 5 => '44', 12 => 'Tier 3- Tier 4'],
            // Bloc B : palier 5 → 6.
            [0 => '12/07/2014 14:22:54', 12 => 'Tier 5- Tier 6', 13 => 'Plank', 21 => '20'],
            [0 => '12/07/2014 14:23:00', 12 => 'Tier 5- Tier 6', 13 => 'Ingot', 20 => '33'],
            // Bloc caché à droite : ignoré.
            [23 => '05/07/2014 13:50:16', 24 => 'Green Wood Plank', 32 => '1'],
        ]);

        $result = (new SilveressParser(self::$catalog))->parseCommon($file);

        self::assertEquals([
            new Measurement('green-wood-plank-to-soft-wood-plank', 75, '2014-06-14T12:24:12', 'common.csv:2'),
            new Measurement('jute-scrap-to-wool-scrap', 61, '2014-06-15T08:00:00', 'common.csv:3'),
            new Measurement('rawhide-leather-section-to-thin-leather-section', 90, '2014-06-15T08:01:00', 'common.csv:4'),
            new Measurement('seasoned-wood-log-to-hard-wood-log', 44, '2014-06-15T08:02:00', 'common.csv:5'),
            new Measurement('elder-wood-plank-to-ancient-wood-plank', 20, '2014-07-12T14:22:54', 'common.csv:6'),
            new Measurement('mithril-ingot-to-orichalcum-ingot', 33, '2014-07-12T14:23:00', 'common.csv:7'),
        ], $result->measurements);
        self::assertSame([], $result->rejections);
    }

    public function testEcarteLesReponsesImpossibles(): void
    {
        $file = $this->csv('common.csv', 34, [
            [0 => '14/06/2014 12:24:12', 1 => 'Plank', 9 => '82.25', 12 => 'Tier 1- Tier 2'],
            [0 => '14/06/2014 12:25:00', 1 => 'Scrap', 2 => '4', 12 => 'Tier 4- Tier 5'],
            [0 => '14/06/2014 12:26:00', 1 => 'Feather', 2 => '50'],
            // Deux recettes donnent un lingot de palier 2 : impossible de choisir.
            [0 => '14/06/2014 12:27:00', 1 => 'Ingot', 8 => '50', 12 => 'Tier 1- Tier 2'],
            [0 => '14/06/2014 12:28:00', 1 => 'Plank', 12 => 'Tier 1- Tier 2'],
        ]);

        $result = (new SilveressParser(self::$catalog))->parseCommon($file);

        self::assertSame([], $result->measurements);
        self::assertSame(['common.csv:2', 'common.csv:3', 'common.csv:4', 'common.csv:5', 'common.csv:6'], array_keys($result->rejections));
        self::assertStringContainsString('pas un entier', $result->rejections['common.csv:2']);
        self::assertStringContainsString('sous le minimum garanti (40)', $result->rejections['common.csv:3']);
        self::assertStringContainsString('inconnu', $result->rejections['common.csv:4']);
        self::assertStringContainsString('plusieurs recettes', $result->rejections['common.csv:5']);
        self::assertStringContainsString('aucune quantité', $result->rejections['common.csv:6']);
    }

    public function testLitLeFichierFine(): void
    {
        $file = $this->csv('fine.csv', 15, [
            [0 => '21/06/2014 04:44:07', 1 => 'Tier 1-Tier 2', 2 => 'Scale', 4 => '23'],
            [0 => '21/06/2014 04:45:00', 1 => 'Tier 3-Tier 4', 2 => 'Bone', 4 => '12'],
            [0 => '21/06/2014 04:46:00', 1 => 'Tier 5-Tier 6', 3 => 'Vial of Blood', 5 => '5'],
            [],
        ]);

        $result = (new SilveressParser(self::$catalog))->parseFine($file);

        self::assertEquals([
            new Measurement('tiny-scale-to-small-scale', 23, '2014-06-21T04:44:07', 'fine.csv:2'),
            new Measurement('bone-to-heavy-bone', 12, '2014-06-21T04:45:00', 'fine.csv:3'),
            new Measurement('vial-of-potent-blood-to-vial-of-powerful-blood', 5, '2014-06-21T04:46:00', 'fine.csv:4'),
        ], $result->measurements);
        self::assertSame([], $result->rejections);
    }

    public function testFichiersDuDepot(): void
    {
        $parser = new SilveressParser(self::$catalog);
        $dir = \dirname(__DIR__, 2).'/data/sources';
        $common = $parser->parseCommon($dir.'/silveress-common.csv');
        $fine = $parser->parseFine($dir.'/silveress-fine.csv');

        $groups = [];
        foreach ([...$common->measurements, ...$fine->measurements] as $m) {
            $group = self::$catalog->recipe($m->recipeId)->yieldGroup();
            $groups[$group] = ($groups[$group] ?? 0) + 1;
        }
        ksort($groups);

        // Comptes de docs/spec.md § 3 (612 base, 90 + 48 fins, 60 fins T5) + 17 base T5 du bloc B.
        self::assertSame(['250x10' => 17, '250x40' => 612, '50x5' => 60, '50x7' => 138], $groups);
        self::assertCount(2, $common->rejections);
        self::assertSame([], $fine->rejections);
    }

    /** @param list<array<int, string>> $rows */
    private function csv(string $name, int $width, array $rows): string
    {
        $path = $this->dir.'/'.$name;
        $handle = fopen($path, 'w');
        fputcsv($handle, array_fill(0, $width, 'en-tête'), escape: '');
        foreach ($rows as $row) {
            fputcsv($handle, array_replace(array_fill(0, $width, ''), $row), escape: '');
        }
        fclose($handle);

        return $path;
    }
}
