<?php

namespace App\Tests\Market;

use App\Market\Fees;
use App\Market\OrderBook;
use App\Market\PriceMode;
use PHPUnit\Framework\TestCase;

final class OrderBookTest extends TestCase
{
    private static function book(): OrderBook
    {
        // Ordres d'achat du plus cher au moins cher, offres de vente du moins cher au plus cher.
        return new OrderBook(19718, buys: [[100, 300], [98, 200], [90, 1000]], sells: [[110, 50], [112, 500]]);
    }

    public function testMeilleursPrix(): void
    {
        self::assertSame(100, self::book()->bestBuy());
        self::assertSame(110, self::book()->bestSell());
        self::assertNull((new OrderBook(1, [], []))->bestBuy());
    }

    public function testVenteImmediateDescendLeCarnet(): void
    {
        $trade = self::book()->sell(400, PriceMode::Instant);

        self::assertSame(400, $trade->quantity);
        self::assertSame(0, $trade->unfilled);
        self::assertSame(300 * Fees::net(100) + 100 * Fees::net(98), $trade->total);
    }

    public function testVenteImmediatePlusGrandeQueLeCarnet(): void
    {
        $trade = self::book()->sell(2000, PriceMode::Instant);

        self::assertSame(1500, $trade->quantity);
        self::assertSame(500, $trade->unfilled);
    }

    public function testVentePatienteUnCuivreSousLaMeilleureOffre(): void
    {
        $trade = self::book()->sell(400, PriceMode::Patient);

        self::assertSame(400 * Fees::net(109), $trade->total);
        self::assertSame(0, $trade->unfilled);
    }

    public function testVentePatienteSansOffreSAligneSurLOrdreDAchat(): void
    {
        $book = new OrderBook(1, buys: [[100, 10]], sells: []);

        self::assertSame(5 * Fees::net(100), $book->sell(5, PriceMode::Patient)->total);
    }

    public function testAchatImmediatDescendLeCarnet(): void
    {
        $trade = self::book()->buy(60, PriceMode::Instant);

        self::assertSame(50 * 110 + 10 * 112, $trade->total);
        self::assertSame(0, $trade->unfilled);
    }

    public function testAchatPatientUnCuivreAuDessusDuMeilleurOrdre(): void
    {
        self::assertSame(60 * 101, self::book()->buy(60, PriceMode::Patient)->total);
    }

    public function testRienAVendreNiAAcheter(): void
    {
        $empty = new OrderBook(1, [], []);

        self::assertSame(['quantity' => 0, 'total' => 0, 'unfilled' => 5], (array) $empty->sell(5, PriceMode::Instant));
        self::assertSame(['quantity' => 0, 'total' => 0, 'unfilled' => 5], (array) $empty->buy(5, PriceMode::Patient));
        self::assertSame(['quantity' => 0, 'total' => 0, 'unfilled' => 0], (array) self::book()->sell(0, PriceMode::Instant));
    }
}
