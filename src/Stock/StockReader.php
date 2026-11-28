<?php

namespace App\Stock;

use App\Catalog\Catalog;
use App\Gw2\BackgroundRefresh;
use App\Gw2\Gw2Api;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Clock\ClockInterface;

/**
 * Lit le stock d'un compte (docs/spec.md § 3) : stockage de matériaux, banque,
 * inventaire partagé, sacs des personnages, livraisons du comptoir, éclats
 * d'esprit, coffres des guildes que le compte dirige (droit guilds facultatif,
 * utile aux seuls chefs). Une source dont la clé n'a pas le droit est sautée
 * et signalée.
 * Frais 5 minutes, puis servi périmé jusqu'à un jour pendant qu'il est relu
 * après la réponse (BackgroundRefresh) ; rafraîchissement demandé : relu tout
 * de suite.
 */
final readonly class StockReader
{
    public const int TTL = 300;
    /** Au-delà, le stock n'est plus servi : la page attend sa relecture. */
    public const int KEEP = 86_400;
    private const int SPIRIT_SHARD = 23;

    /** Source → [chemin, droits nécessaires]. */
    private const array SOURCES = [
        'materials' => ['/v2/account/materials', ['inventories']],
        'bank' => ['/v2/account/bank', ['inventories']],
        'shared' => ['/v2/account/inventory', ['inventories']],
        'characters' => ['/v2/characters', ['characters', 'inventories']],
        'delivery' => ['/v2/commerce/delivery', ['tradingpost']],
    ];

    public function __construct(
        private Gw2Api $api,
        private Catalog $catalog,
        private CacheItemPoolInterface $cache,
        private ClockInterface $clock,
        private BackgroundRefresh $refresh,
    ) {
    }

    /** @param list<string> $permissions droits de la clé (ApiKeyVault::describe) */
    public function read(string $profile, #[\SensitiveParameter] string $key, array $permissions, bool $refresh = false): Stock
    {
        $now = $this->clock->now()->getTimestamp();
        $cacheKey = 'gw2.stock.'.$profile.'.'.substr(hash('sha256', $key), 0, 12);
        $item = $this->cache->getItem($cacheKey);
        $cached = $item->isHit() ? $item->get() : null;
        $age = $cached instanceof Stock ? $now - (int) strtotime($cached->fetchedAt) : null;
        if ($refresh || null === $age || $age >= self::KEEP) {
            return $this->store($cacheKey, $key, $permissions);
        }
        if ($age >= self::TTL) {
            $this->refresh->defer('stock.'.$profile, function () use ($cacheKey, $key, $permissions): void {
                $this->store($cacheKey, $key, $permissions);
            });
        }

        return $cached;
    }

    /** @param list<string> $permissions */
    private function store(string $cacheKey, #[\SensitiveParameter] string $key, array $permissions): Stock
    {
        $stock = $this->fetch($key, $permissions, $this->clock->now()->getTimestamp());
        $this->cache->save($this->cache->getItem($cacheKey)->set($stock)->expiresAfter(self::KEEP));

        return $stock;
    }

    /** @param list<string> $permissions */
    private function fetch(string $key, array $permissions, int $now): Stock
    {
        $items = [];
        $skipped = [];
        $add = function (string $source, ?array $entry) use (&$items): void {
            if (null === $entry || !isset($entry['id'], $entry['count']) || !$this->catalog->hasItem((int) $entry['id'])) {
                return;
            }
            $items[(int) $entry['id']][$source] = ($items[(int) $entry['id']][$source] ?? 0) + (int) $entry['count'];
        };

        foreach (self::SOURCES as $source => [$path, $needed]) {
            if ([] !== array_diff($needed, $permissions)) {
                $skipped[] = $source;
                continue;
            }
            $data = $this->api->authenticated($path, $key, 'characters' === $source ? ['ids' => 'all'] : []);
            $entries = match ($source) {
                'delivery' => $data['items'] ?? [],
                'characters' => array_merge(...array_map(
                    static fn (array $character): array => array_merge(...array_map(
                        static fn (?array $bag): array => $bag['inventory'] ?? [],
                        $character['bags'] ?? [],
                    ) ?: [[]]),
                    $data,
                ) ?: [[]]),
                default => $data,
            };
            foreach ($entries as $entry) {
                $add($source, $entry);
            }
        }

        // Coffres des guildes dirigées : lisibles par la seule clé du chef (droit guilds).
        if (\in_array('guilds', $permissions, true)) {
            foreach ($this->api->authenticated('/v2/account', $key)['guild_leader'] ?? [] as $guild) {
                foreach ($this->api->authenticated('/v2/guild/'.rawurlencode((string) $guild).'/stash', $key) as $section) {
                    foreach ($section['inventory'] ?? [] as $entry) {
                        $add('guild', $entry);
                    }
                }
            }
        }

        $shards = null;
        if (\in_array('wallet', $permissions, true)) {
            $shards = 0;
            foreach ($this->api->authenticated('/v2/account/wallet', $key) as $currency) {
                if (self::SPIRIT_SHARD === ($currency['id'] ?? null)) {
                    $shards = (int) $currency['value'];
                }
            }
        }

        return new Stock($items, $shards, $skipped, gmdate('Y-m-d\TH:i:sP', $now));
    }
}
