<?php

namespace App\Tests\Market;

use App\Gw2\Gw2Api;
use App\Market\Market;
use App\Market\OrderBook;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;

final class MarketTest extends TestCase
{
    /** @var list<string> */
    private array $urls = [];

    private function market(ArrayAdapter $cache, MockClock $clock): Market
    {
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

        return new Market(new Gw2Api($client), $cache, $clock);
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

        $clock->modify('+6 minutes');
        $market->books([100]);
        self::assertCount(3, $this->urls);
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
