<?php

namespace App\Tests\Sales;

use App\Catalog\Catalog;
use App\Gw2\Gw2Api;
use App\Sales\SalesRepository;
use App\Sales\SalesSync;
use App\Storage\Database;
use App\Tests\Http\FakeGw2Api;
use App\Tests\Storage\TestDatabase;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;

final class SalesSyncTest extends TestCase
{
    private Database $db;

    protected function setUp(): void
    {
        $this->db = TestDatabase::withCatalog();
        FakeGw2Api::$sells = FakeGw2Api::defaultSells();
        FakeGw2Api::$sellPages = [];
    }

    private function sync(int $pageSize = 200): SalesSync
    {
        return new SalesSync(new Gw2Api(new MockHttpClient(new FakeGw2Api(), 'https://api.guildwars2.com')), TestDatabase::catalog(), $this->db, $pageSize);
    }

    public function testGardeLesVentesDuCatalogue(): void
    {
        self::assertSame(2, $this->sync()->sync('alice', 'cle-complete'));

        $rows = $this->db->pdo()->query('SELECT id, profile, item_id, quantity, price, purchased FROM sales ORDER BY id')->fetchAll();
        self::assertSame([3001, 3003], array_column($rows, 'id'), 'objet 12345 hors catalogue : ignoré');
        self::assertSame(['alice', 24342, 10, 120, '2026-11-27T08:00:00+00:00'], [$rows[1]['profile'], $rows[1]['item_id'], $rows[1]['quantity'], $rows[1]['price'], $rows[1]['purchased']]);
    }

    public function testRelanceSansDoublonEtArretDesQueLesVentesSontConnues(): void
    {
        $this->sync(pageSize: 1)->sync('alice', 'cle-complete');
        FakeGw2Api::$sellPages = [];
        array_unshift(FakeGw2Api::$sells, ['id' => 3004, 'item_id' => 24342, 'price' => 125, 'quantity' => 2, 'created' => '2026-11-27T09:00:00+00:00', 'purchased' => '2026-11-27T10:00:00+00:00']);

        self::assertSame(1, $this->sync(pageSize: 1)->sync('alice', 'cle-complete'));
        self::assertSame([0, 1], FakeGw2Api::$sellPages, 'page 1 = vente déjà connue : on s\'arrête');
        self::assertSame(3, (int) $this->db->pdo()->query('SELECT COUNT(*) FROM sales')->fetchColumn());
    }

    public function testHistoriqueConserveAuDelaDe90Jours(): void
    {
        $this->sync()->sync('alice', 'cle-complete');
        FakeGw2Api::$sells = [];

        self::assertSame(0, $this->sync()->sync('alice', 'cle-complete'));
        self::assertSame(2, (int) $this->db->pdo()->query('SELECT COUNT(*) FROM sales')->fetchColumn());
    }

    public function testResumeParMateriau(): void
    {
        $this->sync()->sync('alice', 'cle-complete');
        array_unshift(FakeGw2Api::$sells, ['id' => 3004, 'item_id' => 24342, 'price' => 2, 'quantity' => 3, 'created' => '2026-11-27T09:00:00+00:00', 'purchased' => '2026-11-27T10:00:00+00:00']);
        $this->sync()->sync('alice', 'cle-complete');

        $summary = (new SalesRepository($this->db))->summary('alice', 24342);

        // 120 c : 6 + 12 de taxes → 102 net ; 2 c : 1 + 1 (minimum) → 0 net.
        self::assertSame(['count' => 2, 'quantity' => 13, 'gross' => 1206, 'net' => 1020], $summary['totals']);
        self::assertSame([3004, 3003], array_column($summary['sales'], 'id'), 'plus récentes d\'abord');
        self::assertSame(['id' => 3003, 'quantity' => 10, 'price' => 120, 'net' => 1020, 'purchased' => '2026-11-27T08:00:00+00:00'], $summary['sales'][1]);
        self::assertSame(['count' => 0, 'quantity' => 0, 'gross' => 0, 'net' => 0], (new SalesRepository($this->db))->summary('bob', 24342)['totals']);
    }
}
