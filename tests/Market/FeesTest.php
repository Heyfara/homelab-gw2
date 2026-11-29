<?php

namespace App\Tests\Market;

use App\Market\Fees;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FeesTest extends TestCase
{
    /**
     * Exemples de la spec (§ 4, Taxes) : 130 c relevé en jeu le 2026-11-27.
     *
     * @return iterable<string, array{int, int, int, int}>
     */
    public static function exemples(): iterable
    {
        yield '2 c' => [2, 1, 1, 0];
        yield '3 c' => [3, 1, 1, 1];
        yield '10 c (0,5 arrondi au-dessus)' => [10, 1, 1, 8];
        yield '14 c' => [14, 1, 1, 12];
        yield '104 c (5,2 → 5)' => [104, 5, 10, 89];
        yield '130 c (relevé en jeu)' => [130, 7, 13, 110];
        yield '1 or' => [10000, 500, 1000, 8500];
    }

    #[DataProvider('exemples')]
    public function testFraisEtNet(int $price, int $listing, int $exchange, int $net): void
    {
        self::assertSame($listing, Fees::listing($price));
        self::assertSame($exchange, Fees::exchange($price));
        self::assertSame($net, Fees::net($price));
    }

    public function testRefuseUnPrixNul(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Fees::net(0);
    }
}
