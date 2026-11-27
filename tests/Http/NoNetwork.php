<?php

namespace App\Tests\Http;

use Symfony\Component\HttpClient\Response\MockResponse;

/** En test, aucun appel ne part sur le réseau : les tests simulent l'API eux-mêmes. */
final class NoNetwork
{
    public function __invoke(string $method, string $url): MockResponse
    {
        throw new \LogicException(\sprintf('Appel réseau interdit en test : %s %s', $method, $url));
    }
}
