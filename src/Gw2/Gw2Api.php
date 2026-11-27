<?php

namespace App\Gw2;

use Symfony\Contracts\HttpClient\HttpClientInterface;

/** Client de l'API officielle https://api.guildwars2.com (endpoints publics). */
final readonly class Gw2Api
{
    /** Nombre maximal d'ids par requête accepté par l'API. */
    private const int PAGE = 200;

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
     * @param array<string, string> $query
     *
     * @return array<mixed>
     */
    private function get(string $path, array $query): array
    {
        $response = $this->gw2Client->request('GET', $path, ['query' => $query]);
        $status = $response->getStatusCode();
        $data = $response->toArray(false);
        // 206 : une partie des ids est invalide ; 404 « all ids provided are invalid » : aucun.
        if (404 === $status && 'all ids provided are invalid' === ($data['text'] ?? null)) {
            return [];
        }
        if ($status >= 400) {
            throw new \RuntimeException(\sprintf('API GW2 %s : HTTP %d, %s', $path, $status, \is_string($data['text'] ?? null) ? $data['text'] : 'sans détail'));
        }

        return $data;
    }
}
