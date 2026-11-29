<?php

namespace App\Silveress;

use App\Catalog\Catalog;
use App\Catalog\Recipe;

/**
 * Lit les réponses du sondage de Silveress (2014), data/sources/silveress-*.csv.
 *
 * Fichier common : deux formulaires côte à côte.
 * - Bloc A (colonnes 0 à 9) : matériau en 1, quantité dans la colonne de sa
 *   famille (2 à 9), palier en 12. Les premières réponses n'ont pas de palier
 *   et des libellés du palier 1 (« Jude Scrap », « Green Wood Plank ») : palier 1.
 * - Bloc B (colonnes 12 à 21) : palier en 12, matériau en 13, quantité en 14 à 21.
 * - Les colonnes 23 et suivantes (« Green Wood Plank » / « 1 ») ne sont pas des
 *   rendements : ignorées.
 *
 * Fichier fine : palier en 1, matériau en 2 (ou 3 pour T5→T6), quantité en 4
 * (ou 5).
 *
 * La recette se déduit de la famille et du palier d'arrivée. Une réponse est
 * écartée (avec sa raison) si sa quantité n'est pas un entier, si elle est
 * sous le minimum garanti, si le matériau est inconnu ou si plusieurs recettes
 * correspondent.
 */
final readonly class SilveressParser
{
    /** Libellé du formulaire → famille de data/recipes.yaml. */
    private const array COMMON_FAMILIES = [
        'Scrap' => 'cloth-scrap',
        'Jude Scrap' => 'cloth-scrap',
        'Leather' => 'leather-section',
        'Leather Section' => 'leather-section',
        // « Leather Strap » n'existe pas en jeu : libellé du premier formulaire,
        // rangé dans la colonne des sections de cuir.
        'Leather Strap' => 'leather-section',
        'Ore' => 'ore',
        'Log' => 'wood-log',
        'Green Log' => 'wood-log',
        'Bolt' => 'cloth-bolt',
        'Jude Bolt' => 'cloth-bolt',
        'Square' => 'leather-square',
        'Leather Square' => 'leather-square',
        'Stretched Leather Square' => 'leather-square',
        'Ingot' => 'ingot',
        'Plank' => 'wood-plank',
        'Green Wood Plank' => 'wood-plank',
    ];

    private const array FINE_FAMILIES = [
        'Bone' => 'bone',
        'Claw' => 'claw',
        'Fang' => 'fang',
        'Scale' => 'scale',
        'Totem' => 'totem',
        'Venom Sac' => 'venom',
        'Vial of Blood' => 'blood',
    ];

    public function __construct(private Catalog $catalog)
    {
    }

    public function parseCommon(string $path): ParseResult
    {
        return $this->parse($path, function (array $row): ?array {
            if ('' !== $row[1]) {
                return [self::COMMON_FAMILIES[$row[1]] ?? null, $row[1], $row[12], array_slice($row, 2, 8)];
            }
            if ('' !== $row[13]) {
                return [self::COMMON_FAMILIES[$row[13]] ?? null, $row[13], $row[12], array_slice($row, 14, 8)];
            }

            return null;
        });
    }

    public function parseFine(string $path): ParseResult
    {
        return $this->parse($path, function (array $row): ?array {
            $label = '' !== $row[2] ? $row[2] : $row[3];
            if ('' === $label) {
                return null;
            }

            return [self::FINE_FAMILIES[$label] ?? null, $label, $row[1], [$row[4], $row[5]]];
        });
    }

    /**
     * @param callable(list<string>): ?array{?string, string, string, list<string>} $read
     *                                                                                    famille, libellé, palier, cases de quantité ; null = ligne vide
     */
    private function parse(string $path, callable $read): ParseResult
    {
        $handle = fopen($path, 'r') ?: throw new \InvalidArgumentException(\sprintf('Fichier illisible : %s.', $path));
        $file = basename($path);
        $measurements = [];
        $rejections = [];

        fgetcsv($handle, escape: '');
        $line = 1;
        while (false !== ($row = fgetcsv($handle, escape: ''))) {
            ++$line;
            $ref = $file.':'.$line;
            $row = array_pad(array_map(static fn (?string $v): string => trim((string) $v), $row), 34, '');
            $parsed = $read($row);
            if (null === $parsed) {
                continue;
            }
            [$family, $label, $tier, $cells] = $parsed;

            try {
                $recipe = $this->recipe($family, $label, $tier);
                $values = array_values(array_filter($cells, static fn (string $v): bool => '' !== $v));
                if (1 !== \count($values)) {
                    throw new \UnexpectedValueException([] === $values ? 'aucune quantité' : 'plusieurs quantités');
                }
                if (1 !== preg_match('/^\d+$/', $values[0])) {
                    throw new \UnexpectedValueException(\sprintf('quantité « %s » : pas un entier', $values[0]));
                }
                $quantity = (int) $values[0];
                if ($quantity < $recipe->minimum) {
                    throw new \UnexpectedValueException(\sprintf('%d pour %s : sous le minimum garanti (%d)', $quantity, $recipe->id, $recipe->minimum));
                }
                $measurements[] = new Measurement($recipe->id, $quantity, self::date($row[0]), $ref);
            } catch (\UnexpectedValueException $e) {
                $rejections[$ref] = $e->getMessage();
            }
        }
        fclose($handle);

        return new ParseResult($measurements, $rejections);
    }

    private function recipe(?string $family, string $label, string $tier): Recipe
    {
        if (null === $family) {
            throw new \UnexpectedValueException(\sprintf('matériau « %s » inconnu', $label));
        }
        $to = 2;
        if ('' !== $tier) {
            if (1 !== preg_match('/^Tier (\d)\s*-\s*Tier (\d)$/', $tier, $m)) {
                throw new \UnexpectedValueException(\sprintf('palier « %s » illisible', $tier));
            }
            $to = (int) $m[2];
        }

        $candidates = array_values(array_filter(
            $this->catalog->recipes(),
            static fn (Recipe $r): bool => $r->output->family === $family && $r->output->tier === $to,
        ));

        return match (\count($candidates)) {
            1 => $candidates[0],
            0 => throw new \UnexpectedValueException(\sprintf('aucune recette %s vers le palier %d', $family, $to)),
            default => throw new \UnexpectedValueException(\sprintf('plusieurs recettes %s vers le palier %d', $family, $to)),
        };
    }

    /** « 14/06/2014 12:24:12 » (heure du tableur, fuseau inconnu) → 2014-06-14T12:24:12. */
    private static function date(string $value): string
    {
        $date = \DateTimeImmutable::createFromFormat('!d/m/Y H:i:s', $value);
        if (false === $date) {
            throw new \UnexpectedValueException(\sprintf('date « %s » illisible', $value));
        }

        return $date->format('Y-m-d\TH:i:s');
    }
}
