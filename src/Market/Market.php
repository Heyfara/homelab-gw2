<?php

namespace App\Market;

use App\Gw2\BackgroundRefresh;
use App\Gw2\Gw2Api;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Clock\ClockInterface;

/**
 * Carnets du comptoir (docs/spec.md § 3) : frais 5 minutes, puis servis
 * périmés jusqu'à un jour pendant qu'ils sont relus après la réponse
 * (BackgroundRefresh). Les objets jamais vus ou trop anciens sont lus tout de
 * suite, en un seul appel.
 */
final class Market
{
    public const int TTL = 300;
    /** Au-delà, un carnet n'est plus servi : la page attend sa relecture. */
    public const int KEEP = 86_400;

    /** @var array<int, true> ids périmés à relire après la réponse */
    private array $stale = [];

    public function __construct(
        private readonly Gw2Api $api,
        private readonly CacheItemPoolInterface $cache,
        private readonly ClockInterface $clock,
        private readonly BackgroundRefresh $refresh,
    ) {
    }

    /**
     * @param list<int> $ids
     *
     * @return array<int, OrderBook> par id ; un objet absent du comptoir n'y figure pas
     */
    public function books(array $ids): array
    {
        $now = $this->clock->now()->getTimestamp();
        $books = [];
        $missing = [];
        foreach (array_unique($ids) as $id) {
            $item = $this->cache->getItem('gw2.book.'.$id);
            $cached = $item->isHit() ? $item->get() : null;
            if (!\is_array($cached) || $now - $cached['at'] >= self::KEEP) {
                $missing[] = $id;
                continue;
            }
            if ($now - $cached['at'] >= self::TTL) {
                $this->stale[$id] = true;
            }
            if (null !== $cached['book']) {
                $books[$id] = self::book($id, $cached['book'], $cached['at']);
            }
        }

        if ([] !== $missing) {
            $books += $this->fetch($missing);
        }
        if ([] !== $this->stale) {
            $this->refresh->defer('market', function (): void {
                $ids = array_keys($this->stale);
                $this->stale = [];
                $this->fetch($ids);
            });
        }

        return $books;
    }

    /**
     * @param list<int> $ids
     *
     * @return array<int, OrderBook>
     */
    private function fetch(array $ids): array
    {
        $now = $this->clock->now()->getTimestamp();
        $fetched = $this->api->listings($ids);
        $books = [];
        foreach ($ids as $id) {
            // Un objet absent du comptoir est aussi gardé, pour ne pas le redemander.
            $item = $this->cache->getItem('gw2.book.'.$id)
                ->set(['at' => $now, 'book' => $fetched[$id] ?? null])
                ->expiresAfter(self::KEEP);
            $this->cache->saveDeferred($item);
            if (isset($fetched[$id])) {
                $books[$id] = self::book($id, $fetched[$id], $now);
            }
        }
        $this->cache->commit();

        return $books;
    }

    /** @param array{buys: list<array{0: int, 1: int}>, sells: list<array{0: int, 1: int}>} $data */
    private static function book(int $id, array $data, int $at): OrderBook
    {
        return new OrderBook($id, $data['buys'], $data['sells'], gmdate('Y-m-d\TH:i:sP', $at));
    }
}
