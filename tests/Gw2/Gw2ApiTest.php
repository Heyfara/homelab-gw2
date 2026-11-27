<?php

namespace App\Tests\Gw2;

use App\Gw2\Gw2Api;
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
        $client = new MockHttpClient(new JsonMockResponse(['text' => 'all ids provided are invalid'], ['http_code' => 404]), 'https://api.guildwars2.com');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('all ids provided are invalid');

        (new Gw2Api($client))->items([1], 'fr');
    }
}
