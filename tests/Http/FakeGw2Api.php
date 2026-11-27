<?php

namespace App\Tests\Http;

use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Seule « API GW2 » joignable en test : carnets fictifs (achat 100 c,
 * vente 120 c, 1 000 exemplaires de chaque côté). Tout autre appel réseau
 * échoue : aucun test ne sort sur le réseau.
 */
final class FakeGw2Api
{
    public static bool $down = false;

    public function __invoke(string $method, string $url): MockResponse
    {
        if (str_starts_with($url, 'https://api.guildwars2.com/v2/commerce/listings?')) {
            if (self::$down) {
                return new JsonMockResponse(['text' => 'API not active'], ['http_code' => 503]);
            }
            parse_str((string) parse_url($url, \PHP_URL_QUERY), $query);

            return new JsonMockResponse(array_map(static fn (string $id): array => [
                'id' => (int) $id,
                'buys' => [['listings' => 1, 'unit_price' => 100, 'quantity' => 1000]],
                'sells' => [['listings' => 1, 'unit_price' => 120, 'quantity' => 1000]],
            ], explode(',', $query['ids'])));
        }

        throw new \LogicException(\sprintf('Appel réseau interdit en test : %s %s', $method, $url));
    }
}
