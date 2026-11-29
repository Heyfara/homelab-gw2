<?php

namespace App\Observation;

use App\Catalog\Catalog;
use App\Catalog\Recipe;
use App\Market\Fees;
use App\Market\Market;
use App\Market\PriceMode;
use App\Profile\ProfileSettingsRepository;
use App\Promotion\Simulator;
use App\Promotion\YieldRepository;
use App\Storage\Database;
use Psr\Clock\ClockInterface;

/**
 * Saisies de résultats de promotion (docs/spec.md § 4, Profit réel).
 *
 * À la saisie : prix bruts du moment (observation_prices), mode de prix,
 * valeurs des pierres et cristaux, quantité et profit prévus (médiane). Le
 * profit est recalculé à la lecture depuis ces prix figés (règle de taxe
 * modifiable) : produits vendus − ingrédients consommés, tous au prix de
 * vente net (après coup, tout ce qui a été consommé était possédé) − pierres
 * et cristaux à la valeur figée.
 */
final readonly class ObservationService
{
    private const int STONE = 20796;
    private const int CRYSTAL = 20799;

    public function __construct(
        private Database $db,
        private Catalog $catalog,
        private YieldRepository $yields,
        private Simulator $simulator,
        private Market $market,
        private ProfileSettingsRepository $settings,
        private ClockInterface $clock,
    ) {
    }

    /** @return int id de la saisie */
    public function record(string $profile, string $recipeId, int $promotions, int $quantity): int
    {
        $recipe = $this->catalog->recipe($recipeId);
        self::validate($recipe, $promotions, $quantity);

        $ids = [];
        foreach ($recipe->ingredients as $g) {
            if (!$g->item->bound) {
                $ids[] = $g->item->id;
            }
        }
        $books = $this->market->books(array_values(array_unique([...$ids, $recipe->output->id])));
        $prices = [];
        foreach ($books as $id => $book) {
            $prices[$id] = [$book->bestBuy(), $book->bestSell()];
        }
        $settings = $this->settings->get($profile);
        $expected = $this->simulator->simulate($this->yields->samples($recipeId), $promotions)->median;

        return $this->db->transaction(function (\PDO $pdo) use ($profile, $recipe, $promotions, $quantity, $prices, $settings, $expected): int {
            $rows = self::rows($recipe, $promotions, $quantity, $prices);
            $pdo->prepare(<<<'SQL'
                INSERT INTO observations (recipe_id, profile, promotions, quantity_total, observed_at, source, price_mode, stone_value, crystal_value, expected_quantity, expected_median)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                SQL)->execute([
                $recipe->id, $profile, $promotions, $quantity, $this->clock->now()->format(\DATE_ATOM), $profile,
                $settings->priceMode->value, $settings->stoneValue, $settings->crystalValue, $expected,
                self::profit(self::withOutput($rows, $expected), $settings->priceMode, $settings->stoneValue, $settings->crystalValue),
            ]);
            $id = (int) $pdo->lastInsertId();
            $insert = $pdo->prepare('INSERT INTO observation_prices (observation_id, item_id, role, quantity, buy_price, sell_price) VALUES (?, ?, ?, ?, ?, ?)');
            foreach ($rows as $r) {
                $insert->execute([$id, $r['item_id'], $r['role'], $r['quantity'], $r['buy_price'], $r['sell_price']]);
            }

            return $id;
        });
    }

    /** Corrige le nombre de promotions et la quantité ; les prix restent ceux de la saisie. */
    public function update(string $profile, int $id, int $promotions, int $quantity): void
    {
        $observation = $this->own($profile, $id);
        $recipe = $this->catalog->recipe($observation['recipe_id']);
        self::validate($recipe, $promotions, $quantity);

        $prices = [];
        foreach ($this->prices($id) as $r) {
            $prices[$r['item_id']] = [$r['buy_price'], $r['sell_price']];
        }
        $rows = self::rows($recipe, $promotions, $quantity, $prices);
        $expected = $this->simulator->simulate($this->yields->samples($recipe->id), $promotions)->median;
        $mode = PriceMode::from($observation['price_mode']);

        $this->db->transaction(static function (\PDO $pdo) use ($id, $promotions, $quantity, $rows, $expected, $mode, $observation): void {
            $pdo->prepare('UPDATE observations SET promotions = ?, quantity_total = ?, expected_quantity = ?, expected_median = ? WHERE id = ?')->execute([
                $promotions, $quantity, $expected,
                self::profit(self::withOutput($rows, $expected), $mode, $observation['stone_value'], $observation['crystal_value']),
                $id,
            ]);
            $set = $pdo->prepare('UPDATE observation_prices SET quantity = ? WHERE observation_id = ? AND item_id = ? AND role = ?');
            foreach ($rows as $r) {
                $set->execute([$r['quantity'], $id, $r['item_id'], $r['role']]);
            }
        });
    }

    public function delete(string $profile, int $id): void
    {
        $this->own($profile, $id);
        $this->db->pdo()->prepare('DELETE FROM observations WHERE id = ?')->execute([$id]);
    }

    /**
     * Saisies d'un profil, la plus récente d'abord.
     *
     * @return list<array<string, mixed>>
     */
    public function list(string $profile): array
    {
        $statement = $this->db->pdo()->prepare('SELECT * FROM observations WHERE profile = ? AND source = ? ORDER BY observed_at DESC, id DESC');
        $statement->execute([$profile, $profile]);

        return array_map(function (array $o): array {
            $mode = PriceMode::from($o['price_mode']);
            $profit = self::profit($this->prices($o['id']), $mode, $o['stone_value'], $o['crystal_value']);

            return [
                'id' => $o['id'],
                'recipeId' => $o['recipe_id'],
                'promotions' => $o['promotions'],
                'quantity' => $o['quantity_total'],
                'expectedQuantity' => $o['expected_quantity'],
                'observedAt' => $o['observed_at'],
                'priceMode' => $o['price_mode'],
                'profit' => $profit,
                'expectedProfit' => $o['expected_median'],
                'luck' => $profit - $o['expected_median'],
            ];
        }, $statement->fetchAll());
    }

    private static function validate(Recipe $recipe, int $promotions, int $quantity): void
    {
        if ($promotions < 1 || $promotions > 1000) {
            throw new \InvalidArgumentException('Nombre de promotions entre 1 et 1000.');
        }
        $min = $recipe->minimum * $promotions;
        $max = $recipe->inputQuantity * $promotions;
        if ($quantity < $min || $quantity > $max) {
            throw new \InvalidArgumentException(\sprintf('Pour %d promotion%s : au moins %d (minimum garanti), au plus %d.', $promotions, $promotions > 1 ? 's' : '', $min, $max));
        }
    }

    /** @return array<string, mixed> */
    private function own(string $profile, int $id): array
    {
        $statement = $this->db->pdo()->prepare('SELECT * FROM observations WHERE id = ? AND profile = ? AND source = ?');
        $statement->execute([$id, $profile, $profile]);

        return $statement->fetch() ?: throw new \OutOfBoundsException(\sprintf('Saisie %d introuvable pour ce profil.', $id));
    }

    /** @return list<array{item_id: int, role: string, quantity: int, buy_price: ?int, sell_price: ?int}> */
    private function prices(int $id): array
    {
        $statement = $this->db->pdo()->prepare('SELECT item_id, role, quantity, buy_price, sell_price FROM observation_prices WHERE observation_id = ? ORDER BY rowid');
        $statement->execute([$id]);

        return $statement->fetchAll();
    }

    /**
     * @param array<int, array{0: ?int, 1: ?int}> $prices [meilleur ordre, meilleure offre] par objet
     *
     * @return list<array{item_id: int, role: string, quantity: int, buy_price: ?int, sell_price: ?int}>
     */
    private static function rows(Recipe $recipe, int $promotions, int $quantity, array $prices): array
    {
        $rows = [];
        foreach ($recipe->ingredients as $g) {
            $rows[] = ['item_id' => $g->item->id, 'role' => 'input', 'quantity' => $g->quantity * $promotions, 'buy_price' => $prices[$g->item->id][0] ?? null, 'sell_price' => $prices[$g->item->id][1] ?? null];
        }
        $out = $recipe->output->id;
        $rows[] = ['item_id' => $out, 'role' => 'output', 'quantity' => $quantity, 'buy_price' => $prices[$out][0] ?? null, 'sell_price' => $prices[$out][1] ?? null];

        return $rows;
    }

    /**
     * @param list<array{item_id: int, role: string, quantity: int, buy_price: ?int, sell_price: ?int}> $rows
     *
     * @return list<array{item_id: int, role: string, quantity: int, buy_price: ?int, sell_price: ?int}>
     */
    private static function withOutput(array $rows, int $quantity): array
    {
        return array_map(static fn (array $r): array => 'output' === $r['role'] ? ['quantity' => $quantity] + $r : $r, $rows);
    }

    /** @param list<array{item_id: int, role: string, quantity: int, buy_price: ?int, sell_price: ?int}> $rows */
    private static function profit(array $rows, PriceMode $mode, ?int $stoneValue, ?int $crystalValue): int
    {
        $profit = 0;
        foreach ($rows as $r) {
            $unit = match ($r['item_id']) {
                self::STONE => $stoneValue ?? 0,
                self::CRYSTAL => $crystalValue ?? 0,
                default => self::unitNet($r['buy_price'], $r['sell_price'], $mode),
            };
            $profit += ('output' === $r['role'] ? 1 : -1) * $unit * $r['quantity'];
        }

        return $profit;
    }

    /** Vente d'un exemplaire, net de taxes, au mode de la saisie. */
    private static function unitNet(?int $bid, ?int $ask, PriceMode $mode): int
    {
        $price = PriceMode::Patient === $mode && null !== $ask ? max(1, $ask - 1) : $bid;

        return null === $price ? 0 : Fees::net($price);
    }
}
