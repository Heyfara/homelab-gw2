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
        // Chef de guilde : droit guilds en plus.
        'cle-chef' => ['account', 'inventories', 'characters', 'wallet', 'tradingpost', 'guilds'],
    ];

    /** Coffre de la guilde dirigée par « cle-chef » : 40 bouts d'os, un objet hors catalogue. */
    public const string GUILD = '4BBB52AA-D768-4FC6-8EDE-C299F2822F0F';
    public const array GUILD_STASH = [
        ['upgrade_id' => 55, 'size' => 50, 'coins' => 0, 'note' => '', 'inventory' => [['id' => 24342, 'count' => 25], null, ['id' => 12345, 'count' => 3]]],
        ['upgrade_id' => 56, 'size' => 50, 'coins' => 0, 'note' => '', 'inventory' => [null, ['id' => 24342, 'count' => 15]]],
    ];

    /**
     * Compte fictif : 500 + 100 + 2 + 8 = 610 bouts d'os (24342), 50 poussières
     * scintillantes (24273), 3 pierres philosophales, un objet hors catalogue
     * (12345), 120 éclats d'esprit.
     */
    public const array ACCOUNT = [
        '/v2/account/materials' => [['id' => 24342, 'category' => 5, 'count' => 500], ['id' => 24273, 'category' => 5, 'count' => 50], ['id' => 12345, 'category' => 5, 'count' => 7]],
        '/v2/account/bank' => [null, ['id' => 24342, 'count' => 100, 'binding' => 'Account']],
        '/v2/account/inventory' => [['id' => 20796, 'count' => 3], null],
        '/v2/characters' => [['name' => 'Perso', 'bags' => [null, ['id' => 8932, 'size' => 20, 'inventory' => [['id' => 24342, 'count' => 2], null]]]]],
        '/v2/commerce/delivery' => ['coins' => 1500, 'items' => [['id' => 24342, 'count' => 8]]],
        '/v2/account/wallet' => [['id' => 1, 'value' => 500000], ['id' => 23, 'value' => 120]],
    ];

    public static int $accountCalls = 0;

    /**
     * Ventes du compte (/v2/commerce/transactions/history/sells), les plus
     * récentes d'abord, servies par pages comme l'API.
     *
     * @var list<array{id: int, item_id: int, price: int, quantity: int, created: string, purchased: string}>
     */
    public static array $sells = [];

    /** Pages d'historique servies (numéros), pour vérifier l'arrêt anticipé. */
    public static array $sellPages = [];

    /** Trois ventes : 10 bouts d'os à 120 c, un objet hors catalogue, 5 poussières à 300 c. */
    public static function defaultSells(): array
    {
        return [
            ['id' => 3003, 'item_id' => 24342, 'price' => 120, 'quantity' => 10, 'created' => '2026-11-26T10:00:00+00:00', 'purchased' => '2026-11-27T08:00:00+00:00'],
            ['id' => 3002, 'item_id' => 12345, 'price' => 50, 'quantity' => 1, 'created' => '2026-11-25T10:00:00+00:00', 'purchased' => '2026-11-26T08:00:00+00:00'],
            ['id' => 3001, 'item_id' => 24273, 'price' => 300, 'quantity' => 5, 'created' => '2026-11-24T10:00:00+00:00', 'purchased' => '2026-11-25T08:00:00+00:00'],
        ];
    }

    /** @param array<string, mixed> $options */
    public function __invoke(string $method, string $url, array $options = []): MockResponse
    {
        $path = (string) parse_url($url, \PHP_URL_PATH);
        if (isset(self::ACCOUNT[$path])) {
            $key = substr((string) ($options['normalized_headers']['authorization'][0] ?? ''), \strlen('Authorization: Bearer '));
            if (!isset(self::KEYS[$key])) {
                return new JsonMockResponse(['text' => 'Invalid access token'], ['http_code' => 401]);
            }
            ++self::$accountCalls;

            return new JsonMockResponse(self::ACCOUNT[$path]);
        }
        if ('/v2/commerce/transactions/history/sells' === $path) {
            $key = substr((string) ($options['normalized_headers']['authorization'][0] ?? ''), \strlen('Authorization: Bearer '));
            if (!isset(self::KEYS[$key])) {
                return new JsonMockResponse(['text' => 'Invalid access token'], ['http_code' => 401]);
            }
            parse_str((string) parse_url($url, \PHP_URL_QUERY), $query);
            $page = (int) ($query['page'] ?? 0);
            $size = (int) ($query['page_size'] ?? 50);
            $total = (int) ceil(\count(self::$sells) / $size);
            if ($page > 0 && $page >= $total) {
                return new JsonMockResponse(['text' => 'page out of range. Use page values 0 - '.($total - 1).'.'], ['http_code' => 400]);
            }
            self::$sellPages[] = $page;

            return new JsonMockResponse(\array_slice(self::$sells, $page * $size, $size), ['response_headers' => ['X-Page-Total' => (string) $total, 'X-Page-Size' => (string) $size]]);
        }
        if ('/v2/guild/'.self::GUILD.'/stash' === $path) {
            $key = substr((string) ($options['normalized_headers']['authorization'][0] ?? ''), \strlen('Authorization: Bearer '));
            if ('cle-chef' !== $key) {
                return new JsonMockResponse(['text' => 'access restricted to guild leaders'], ['http_code' => 403]);
            }
            ++self::$accountCalls;

            return new JsonMockResponse(self::GUILD_STASH);
        }
        if (\in_array($path, ['/v2/tokeninfo', '/v2/account'], true)) {
            $key = substr((string) ($options['normalized_headers']['authorization'][0] ?? ''), \strlen('Authorization: Bearer '));
            if (!isset(self::KEYS[$key])) {
                return new JsonMockResponse(['text' => 'Invalid access token'], ['http_code' => 401]);
            }

            return new JsonMockResponse('/v2/tokeninfo' === $path
                ? ['id' => 'x', 'name' => 'gw2.home', 'permissions' => self::KEYS[$key]]
                : ['id' => 'x', 'name' => 'Alice.1234'] + (\in_array('guilds', self::KEYS[$key], true) ? ['guild_leader' => [self::GUILD]] : []));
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
