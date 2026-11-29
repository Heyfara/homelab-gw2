<?php

namespace App\Tests\Gw2;

use App\Gw2\Gw2Api;
use App\Gw2\InvalidApiKeyException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;

final class Gw2ApiTest extends TestCase
{
    public function testDemandeLesObjetsParPaquetsDe200(): void
    {
        $urls = [];
        $client = new MockHttpClient(static function (string $method, string $url) use (&$urls): JsonMockResponse {
            $urls[] = $url;
            parse_str((string) parse_url($url, \PHP_URL_QUERY), $query);

            return new JsonMockResponse(array_map(
                static fn (string $id): array => ['id' => (int) $id, 'name' => 'Objet '.$id, 'icon' => 'https://render/'.$id.'.png'],
                explode(',', $query['ids']),
            ));
        }, 'https://api.guildwars2.com');

        $items = (new Gw2Api($client))->items(range(1, 250), 'fr');

        self::assertCount(250, $items);
        self::assertSame(['id' => 7, 'name' => 'Objet 7', 'icon' => 'https://render/7.png'], $items[7]);
        self::assertCount(2, $urls);
        self::assertStringStartsWith('https://api.guildwars2.com/v2/items?', $urls[0]);
        self::assertStringContainsString('lang=fr', $urls[0]);
    }

    public function testSignaleUneErreurDeLApi(): void
    {
        $client = new MockHttpClient(new JsonMockResponse(['text' => 'API not active'], ['http_code' => 503]), 'https://api.guildwars2.com');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('API not active');

        (new Gw2Api($client))->items([1], 'fr');
    }

    public function testVerifieUneCle(): void
    {
        $seen = [];
        $client = new MockHttpClient(static function (string $method, string $url, array $options) use (&$seen): JsonMockResponse {
            $seen[] = [parse_url($url, \PHP_URL_PATH), $options['normalized_headers']['authorization'][0] ?? null];

            return str_ends_with((string) parse_url($url, \PHP_URL_PATH), '/tokeninfo')
                ? new JsonMockResponse(['id' => 'x', 'name' => 'gw2.home', 'permissions' => ['account', 'wallet']])
                : new JsonMockResponse(['id' => 'abc', 'name' => 'Alice.1234']);
        }, 'https://api.guildwars2.com');

        $info = (new Gw2Api($client))->tokenInfo('CLE');

        self::assertSame(['account' => 'Alice.1234', 'permissions' => ['account', 'wallet']], $info);
        self::assertSame([['/v2/tokeninfo', 'Authorization: Bearer CLE'], ['/v2/account', 'Authorization: Bearer CLE']], $seen);
    }

    public function testCleRefusee(): void
    {
        $client = new MockHttpClient(new JsonMockResponse(['text' => 'Invalid access token'], ['http_code' => 401]), 'https://api.guildwars2.com');

        $this->expectException(InvalidApiKeyException::class);

        (new Gw2Api($client))->tokenInfo('MAUVAISE');
    }

    /** Clé bien formée mais inconnue de l'API : 400 « invalid key » (vu le 2026-11-27). */
    public function testCleInconnue(): void
    {
        $client = new MockHttpClient(new JsonMockResponse(['text' => 'invalid key'], ['http_code' => 400]), 'https://api.guildwars2.com');

        $this->expectException(InvalidApiKeyException::class);
        $this->expectExceptionMessage('invalid key');

        (new Gw2Api($client))->tokenInfo('00000000-0000-0000-0000-00000000000000000000-0000-0000-0000-000000000000');
    }

    public function testParcourtLesPagesAuthentifiees(): void
    {
        $urls = [];
        $client = new MockHttpClient(static function (string $method, string $url) use (&$urls): JsonMockResponse {
            $urls[] = $url;
            parse_str((string) parse_url($url, \PHP_URL_QUERY), $query);

            return new JsonMockResponse([['id' => (int) $query['page']]], ['response_headers' => ['X-Page-Total' => '3']]);
        }, 'https://api.guildwars2.com');

        $pages = iterator_to_array((new Gw2Api($client))->authenticatedPages('/v2/commerce/transactions/history/sells', 'CLE'), false);

        self::assertSame([[['id' => 0]], [['id' => 1]], [['id' => 2]]], $pages);
        self::assertSame('https://api.guildwars2.com/v2/commerce/transactions/history/sells?page=0&page_size=200', $urls[0]);
    }

    public function testPagesSArreteSiLAppelantSArrete(): void
    {
        $calls = 0;
        $client = new MockHttpClient(static function () use (&$calls): JsonMockResponse {
            ++$calls;

            return new JsonMockResponse([['id' => $calls]], ['response_headers' => ['X-Page-Total' => '10']]);
        }, 'https://api.guildwars2.com');

        foreach ((new Gw2Api($client))->authenticatedPages('/v2/commerce/transactions/history/sells', 'CLE') as $page) {
            break;
        }

        self::assertSame(1, $calls);
    }

    public function testHistoriqueVide(): void
    {
        $client = new MockHttpClient(new JsonMockResponse([], ['response_headers' => ['X-Page-Total' => '0']]), 'https://api.guildwars2.com');

        self::assertSame([], iterator_to_array((new Gw2Api($client))->authenticatedPages('/v2/commerce/transactions/history/sells', 'CLE'), false));
    }
}
