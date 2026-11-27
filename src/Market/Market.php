<?php

namespace App\Market;

use App\Gw2\Gw2Api;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Clock\ClockInterface;

/**
 * Carnets du comptoir, gardés 5 minutes (docs/spec.md § 3). Les objets
 * manquants ou périmés sont demandés en un seul appel.
 */
final readonly class Market
{
    public const int TTL = 300;

    public function __construct(
        private Gw2Api $api,
        private CacheItemPoolInterface $cache,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @param list<int> $ids
     *
     * @return array<int, OrderBook> par id ; un objet absent du comptoir n'y figure pas
     */
    public function books(array $ids): array
    {
        $now = $this->clock->now();
        $books = [];
        $missing = [];
        foreach (array_unique($ids) as $id) {
            $item = $this->cache->getItem('gw2.book.'.$id);
            $cached = $item->isHit() ? $item->get() : null;
            if (\is_array($cached) && $now->getTimestamp() - $cached['at'] < self::TTL) {
                if (null !== $cached['book']) {
                    $books[$id] = self::book($id, $cached['book'], $cached['at']);
                }
            } else {
                $missing[] = $id;
            }
        }

        if ([] !== $missing) {
            $fetched = $this->api->listings($missing);
            foreach ($missing as $id) {
                // Un objet absent du comptoir est aussi gardé, pour ne pas le redemander.
                $item = $this->cache->getItem('gw2.book.'.$id)
                    ->set(['at' => $now->getTimestamp(), 'book' => $fetched[$id] ?? null])
                    ->expiresAfter(self::TTL);
                $this->cache->saveDeferred($item);
                if (isset($fetched[$id])) {
                    $books[$id] = self::book($id, $fetched[$id], $now->getTimestamp());
                }
            }
            $this->cache->commit();
        }

        return $books;
    }

    /** @param array{buys: list<array{0: int, 1: int}>, sells: list<array{0: int, 1: int}>} $data */
    private static function book(int $id, array $data, int $at): OrderBook
    {
        return new OrderBook($id, $data['buys'], $data['sells'], gmdate('Y-m-d\TH:i:sP', $at));
    }
}
