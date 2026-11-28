<?php

namespace App\Tests\Market;

use App\Gw2\BackgroundRefresh;
use App\Gw2\Gw2Api;
use App\Market\Market;
use App\Market\OrderBook;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;

final class MarketTest extends TestCase
{
    /** @var list<string> */
    private array $urls = [];

    private BackgroundRefresh $refresh;

    private function market(ArrayAdapter $cache, MockClock $clock): Market
    {
        $this->refresh = new BackgroundRefresh(new ArrayAdapter(), new NullLogger());
        $client = new MockHttpClient(function (string $method, string $url): JsonMockResponse {
            $this->urls[] = $url;
            parse_str((string) parse_url($url, \PHP_URL_QUERY), $query);
            $ids = array_map(intval(...), explode(',', $query['ids']));
            $known = array_values(array_filter($ids, static fn (int $id): bool => $id < 1000));
            if ([] === $known) {
                return new JsonMockResponse(['text' => 'all ids provided are invalid'], ['http_code' => 404]);
            }

            return new JsonMockResponse(array_map(static fn (int $id): array => [
                'id' => $id,
                'buys' => [['listings' => 1, 'unit_price' => $id, 'quantity' => 10], ['listings' => 3, 'unit_price' => $id - 1, 'quantity' => 50]],
                'sells' => [['listings' => 2, 'unit_price' => $id + 10, 'quantity' => 20]],
            ], $known), ['http_code' => \count($known) < \count($ids) ? 206 : 200]);
        }, 'https://api.guildwars2.com');

        return new Market(new Gw2Api($client), $cache, $clock, $this->refresh);
    }

    public function testLitLesCarnetsEnUnSeulAppel(): void
    {
        $books = $this->market(new ArrayAdapter(), new MockClock('2026-11-27 18:00:00'))->books([100, 200]);

        self::assertEquals(new OrderBook(100, [[100, 10], [99, 50]], [[110, 20]], '2026-11-27T18:00:00+00:00'), $books[100]);
        self::assertSame(200, $books[200]->bestBuy());
        self::assertCount(1, $this->urls);
        self::assertStringStartsWith('https://api.guildwars2.com/v2/commerce/listings?', $this->urls[0]);
    }

    public function testCacheDeCinqMinutes(): void
    {
        $cache = new ArrayAdapter();
        $clock = new MockClock('2026-11-27 18:00:00');
        $market = $this->market($cache, $clock);

        $market->books([100]);
        $market->books([100, 200]);
        self::assertCount(2, $this->urls);
        self::assertStringContainsString('ids=200&', $this->urls[1].'&');
        self::assertFalse($this->refresh->pending());
    }

    public function testCarnetPerimeServiPuisRafraichiApresLaReponse(): void
    {
        $cache = new ArrayAdapter();
        $clock = new MockClock('2026-11-27 18:00:00');
        $market = $this->market($cache, $clock);
        $market->books([100, 200]);

        $clock->modify('+6 minutes');
        $books = $market->books([100]);
        $books += $market->books([200, 300]);
        self::assertSame('2026-11-27T18:00:00+00:00', $books[100]->fetchedAt, 'ancien carnet servi tel quel');
        self::assertSame('2026-11-27T18:00:00+00:00', $books[200]->fetchedAt);
        self::assertSame('2026-11-27T18:06:00+00:00', $books[300]->fetchedAt, 'jamais vu : lu tout de suite');
        self::assertCount(2, $this->urls);
        self::assertTrue($this->refresh->pending());

        $this->refresh->run();
        self::assertCount(3, $this->urls, 'un seul appel pour tous les carnets périmés');
        self::assertStringContainsString('ids=100%2C200&', $this->urls[2].'&');
        self::assertSame('2026-11-27T18:06:00+00:00', $market->books([100])[100]->fetchedAt);
        self::assertFalse($this->refresh->pending());
    }

    public function testCarnetTropAncienRelu(): void
    {
        $cache = new ArrayAdapter();
        $clock = new MockClock('2026-11-27 18:00:00');
        $market = $this->market($cache, $clock);
        $market->books([100]);

        $clock->modify('+25 hours');
        self::assertSame('2026-11-28T19:00:00+00:00', $market->books([100])[100]->fetchedAt);
        self::assertCount(2, $this->urls);
        self::assertFalse($this->refresh->pending());
    }

    public function testObjetAbsentDuComptoir(): void
    {
        $market = $this->market(new ArrayAdapter(), new MockClock());

        $books = $market->books([100, 5000]);
        self::assertArrayHasKey(100, $books);
        self::assertArrayNotHasKey(5000, $books);

        self::assertSame([], $market->books([6000]));
    }
}
