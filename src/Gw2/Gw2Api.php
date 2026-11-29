<?php

namespace App\Gw2;

use Symfony\Contracts\HttpClient\HttpClientInterface;

/** Client de l'API officielle https://api.guildwars2.com (endpoints publics). */
final readonly class Gw2Api
{
    /** Droits de clé nécessaires (docs/spec.md § 3). */
    public const array REQUIRED_PERMISSIONS = ['account', 'inventories', 'characters', 'wallet', 'tradingpost'];

    /** Nombre maximal d'ids par requête accepté par l'API. */
    public const int PAGE = 200;

    public function __construct(private HttpClientInterface $gw2Client)
    {
    }

    /**
     * @param list<int> $ids
     *
     * @return array<int, array{id: int, name: string, icon: string}> par id
     */
    public function items(array $ids, string $lang): array
    {
        $items = [];
        foreach (array_chunk($ids, self::PAGE) as $chunk) {
            foreach ($this->get('/v2/items', ['ids' => implode(',', $chunk), 'lang' => $lang]) as $item) {
                $items[$item['id']] = ['id' => $item['id'], 'name' => $item['name'], 'icon' => $item['icon']];
            }
        }

        return $items;
    }

    /**
     * Carnets d'ordres. Un id absent du comptoir (objet lié au compte) est
     * simplement absent du résultat.
     *
     * @param list<int> $ids
     *
     * @return array<int, array{buys: list<array{0: int, 1: int}>, sells: list<array{0: int, 1: int}>}> par id
     */
    public function listings(array $ids): array
    {
        $books = [];
        foreach (array_chunk($ids, self::PAGE) as $chunk) {
            foreach ($this->get('/v2/commerce/listings', ['ids' => implode(',', $chunk)]) as $book) {
                $levels = static fn (array $side): array => array_map(
                    static fn (array $level): array => [(int) $level['unit_price'], (int) $level['quantity']],
                    $side,
                );
                $books[$book['id']] = ['buys' => $levels($book['buys']), 'sells' => $levels($book['sells'])];
            }
        }

        return $books;
    }

    /**
     * Compte et droits d'une clé (écran Réglages).
     *
     * @return array{account: string, permissions: list<string>}
     */
    public function tokenInfo(#[\SensitiveParameter] string $key): array
    {
        $token = $this->get('/v2/tokeninfo', [], $key);
        $account = $this->get('/v2/account', [], $key);

        return ['account' => (string) $account['name'], 'permissions' => array_values(array_map('strval', $token['permissions'] ?? []))];
    }

    /**
     * Requête authentifiée par la clé d'un profil (stock, portefeuille…).
     *
     * @param array<string, string> $query
     *
     * @return array<mixed>
     */
    public function authenticated(string $path, #[\SensitiveParameter] string $key, array $query = []): array
    {
        return $this->get($path, $query, $key);
    }

    /**
     * Parcourt un endpoint authentifié paginé (historique du comptoir…), page
     * après page, selon l'en-tête X-Page-Total. L'appelant peut s'arrêter à
     * tout moment : les pages suivantes ne sont pas demandées.
     *
     * @return \Generator<int, list<array<string, mixed>>>
     */
    public function authenticatedPages(string $path, #[\SensitiveParameter] string $key, int $pageSize = self::PAGE): \Generator
    {
        $page = 0;
        do {
            [$data, $headers] = $this->send($path, ['page' => (string) $page, 'page_size' => (string) $pageSize], $key);
            if ([] === $data) {
                return;
            }
            yield $data;
            $total = (int) ($headers['x-page-total'][0] ?? 1);
        } while (++$page < $total);
    }

    /**
     * @param array<string, string> $query
     *
     * @return array<mixed>
     */
    private function get(string $path, array $query, #[\SensitiveParameter] ?string $key = null): array
    {
        return $this->send($path, $query, $key)[0];
    }

    /**
     * @param array<string, string> $query
     *
     * @return array{0: array<mixed>, 1: array<string, list<string>>} données, en-têtes
     */
    private function send(string $path, array $query, #[\SensitiveParameter] ?string $key = null): array
    {
        $options = ['query' => $query];
        if (null !== $key) {
            $options['auth_bearer'] = $key;
        }
        $response = $this->gw2Client->request('GET', $path, $options);
        $status = $response->getStatusCode();
        $data = $response->toArray(false);
        // 206 : une partie des ids est invalide ; 404 « all ids provided are invalid » : aucun.
        if (404 === $status && 'all ids provided are invalid' === ($data['text'] ?? null)) {
            return [[], []];
        }
        // Clé mal formée : 401 ; bien formée mais inconnue : 400 « invalid key ».
        $refused = \in_array($status, [401, 403], true)
            || (400 === $status && 'invalid key' === strtolower((string) ($data['text'] ?? '')));
        if (null !== $key && $refused) {
            throw new InvalidApiKeyException(\sprintf('Clé GW2 refusée : %s', \is_string($data['text'] ?? null) ? $data['text'] : 'HTTP '.$status));
        }
        if ($status >= 400) {
            throw new \RuntimeException(\sprintf('API GW2 %s : HTTP %d, %s', $path, $status, \is_string($data['text'] ?? null) ? $data['text'] : 'sans détail'));
        }

        return [$data, $response->getHeaders(false)];
    }
}
