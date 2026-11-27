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

    /** Clés fictives acceptées : droits de chacune. */
    public const array KEYS = [
        'cle-complete' => ['account', 'inventories', 'characters', 'wallet', 'tradingpost', 'unlocks'],
        'cle-partielle' => ['account', 'wallet', 'tradingpost'],
    ];

    /** @param array<string, mixed> $options */
    public function __invoke(string $method, string $url, array $options = []): MockResponse
    {
        $path = (string) parse_url($url, \PHP_URL_PATH);
        if (\in_array($path, ['/v2/tokeninfo', '/v2/account'], true)) {
            $key = substr((string) ($options['normalized_headers']['authorization'][0] ?? ''), \strlen('Authorization: Bearer '));
            if (!isset(self::KEYS[$key])) {
                return new JsonMockResponse(['text' => 'Invalid access token'], ['http_code' => 401]);
            }

            return new JsonMockResponse('/v2/tokeninfo' === $path
                ? ['id' => 'x', 'name' => 'gw2.home', 'permissions' => self::KEYS[$key]]
                : ['id' => 'x', 'name' => 'Alice.1234']);
        }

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
