<?php

namespace App\Catalog;

use Symfony\Component\Yaml\Yaml;

/**
 * Lit data/recipes.yaml (format décrit en tête du fichier) et refuse toute
 * incohérence : le fichier est relu en PR, une erreur doit sauter aux yeux.
 */
final class CatalogLoader
{
    private const array CATEGORIES = ['common', 'refined', 'fine'];

    public function load(string $path): Catalog
    {
        $content = @file_get_contents($path);
        if (false === $content) {
            throw new \InvalidArgumentException(\sprintf('Catalogue illisible : %s.', $path));
        }

        return $this->parse($content);
    }

    public function parse(string $yaml): Catalog
    {
        $data = Yaml::parse($yaml);

        /** @var array<string, Item> $byName */
        $byName = [];
        $byId = [];
        $add = static function (Item $item) use (&$byName, &$byId): void {
            if (isset($byId[$item->id])) {
                throw new \InvalidArgumentException(\sprintf('id %d en double (« %s » et « %s »).', $item->id, $byId[$item->id]->name, $item->name));
            }
            if (isset($byName[$item->name])) {
                throw new \InvalidArgumentException(\sprintf('Objet « %s » en double.', $item->name));
            }
            $byName[$item->name] = $byId[$item->id] = $item;
        };

        foreach ($data['bound'] ?? [] as $name => $id) {
            $add(new Item((int) $id, (string) $name, null, null, null, true));
        }

        foreach ($data['families'] ?? [] as $family => $def) {
            $category = $def['category'] ?? null;
            if (!\in_array($category, self::CATEGORIES, true)) {
                throw new \InvalidArgumentException(\sprintf('Famille « %s » : catégorie « %s » inconnue (%s).', $family, $category, implode(', ', self::CATEGORIES)));
            }
            foreach ($def['items'] ?? [] as $name => $item) {
                $add(new Item((int) $item['id'], (string) $name, (string) $family, $category, (int) $item['tier'], false));
            }
        }

        $find = static fn (string $name, string $context): Item => $byName[$name]
            ?? throw new \InvalidArgumentException(\sprintf('%s : objet « %s » inconnu.', $context, $name));

        $recipes = [];
        foreach ($data['families'] ?? [] as $family => $def) {
            foreach ($def['recipes'] ?? [] as $i => $r) {
                $context = \sprintf('Famille « %s », recette %d', $family, $i + 1);
                $output = $find((string) ($r['output'] ?? ''), $context);
                $context .= \sprintf(' (%s)', $output->name);
                if (!isset($r['minimum']) || !\is_int($r['minimum']) || $r['minimum'] < 1) {
                    throw new \InvalidArgumentException($context.' : minimum manquant ou invalide.');
                }

                $ingredients = [];
                $input = null;
                foreach ($r['ingredients'] ?? [] as $name => $quantity) {
                    $item = $find((string) $name, $context);
                    $ingredients[] = new Ingredient($item, (int) $quantity);
                    if ($item !== $output && $item->family === $output->family) {
                        $input = $input ? throw new \InvalidArgumentException($context.' : plusieurs matériaux de départ.') : $ingredients[array_key_last($ingredients)];
                    }
                }
                if (!array_filter($ingredients, static fn (Ingredient $g): bool => $g->item === $output && 1 === $g->quantity)) {
                    throw new \InvalidArgumentException(\sprintf('%s : « %s » doit figurer une fois parmi les ingrédients.', $context, $output->name));
                }
                if (null === $input) {
                    throw new \InvalidArgumentException($context.' : matériau de départ (même famille) introuvable.');
                }

                $id = self::slug($input->item->name.' to '.$output->name);
                if (isset($recipes[$id])) {
                    throw new \InvalidArgumentException(\sprintf('Recette « %s » en double.', $id));
                }
                $recipes[$id] = new Recipe($id, $output, $input->item, $input->quantity, (int) $output->tier - 1, (string) $output->category, $r['minimum'], $ingredients);
            }
        }

        return new Catalog($byId, $recipes);
    }

    /** Noms anglais du wiki, en ASCII : « Iron Ore to Platinum Ore » → iron-ore-to-platinum-ore. */
    private static function slug(string $value): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($value)), '-');
    }
}
