<?php

namespace App\Tests\Controller;

use App\Storage\Migrator;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class SettingsControllerTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        @unlink(self::getContainer()->getParameter('kernel.cache_dir').'/gw2.sqlite');
        self::getContainer()->get(Migrator::class)->migrate();
    }

    /** @return array<string, mixed>|null */
    private function json(string $method, string $url, ?array $body = null, array $headers = []): ?array
    {
        $this->client->request($method, $url, server: ['CONTENT_TYPE' => 'application/json', ...$headers], content: null === $body ? null : json_encode($body));

        return json_decode((string) $this->client->getResponse()->getContent(), true);
    }

    public function testReglagesParDefaut(): void
    {
        self::assertSame(
            ['stoneValue' => 0, 'crystalValue' => 0, 'priceMode' => 'instant', 'apiKey' => null, 'requiredPermissions' => ['account', 'inventories', 'characters', 'wallet', 'tradingpost']],
            $this->json('GET', '/api/profiles/alice/settings'),
        );
    }

    public function testEnregistreLesReglages(): void
    {
        $data = $this->json('PUT', '/api/profiles/alice/settings', ['stoneValue' => 30, 'crystalValue' => 1200, 'priceMode' => 'patient']);

        self::assertResponseIsSuccessful();
        self::assertSame([30, 1200, 'patient'], [$data['stoneValue'], $data['crystalValue'], $data['priceMode']]);
        self::assertSame(30, $this->json('GET', '/api/profiles/alice/settings')['stoneValue']);
    }

    public function testRefuseDesReglagesInvalides(): void
    {
        $this->json('PUT', '/api/profiles/alice/settings', ['stoneValue' => -1, 'crystalValue' => 0, 'priceMode' => 'instant']);
        self::assertResponseStatusCodeSame(422);

        $this->json('PUT', '/api/profiles/alice/settings', ['stoneValue' => 0, 'crystalValue' => 0, 'priceMode' => 'vite']);
        self::assertResponseStatusCodeSame(422);
    }

    public function testCleCompleteEnregistreeSansJamaisEtreRenvoyee(): void
    {
        $data = $this->json('PUT', '/api/profiles/alice/api-key', ['apiKey' => 'cle-complete']);

        self::assertResponseIsSuccessful();
        self::assertSame('Alice.1234', $data['apiKey']['account']);
        self::assertSame([], $data['apiKey']['missing']);
        self::assertStringNotContainsString('cle-complete', (string) $this->client->getResponse()->getContent());
    }

    public function testCleSansTousLesDroits(): void
    {
        $data = $this->json('PUT', '/api/profiles/alice/api-key', ['apiKey' => '  cle-partielle ']);

        self::assertResponseIsSuccessful();
        self::assertSame(['inventories', 'characters'], $data['apiKey']['missing']);
    }

    public function testCleRefuseeNonEnregistree(): void
    {
        $data = $this->json('PUT', '/api/profiles/alice/api-key', ['apiKey' => 'pas-une-cle']);

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('Invalid access token', $data['detail']);
        self::assertNull($this->json('GET', '/api/profiles/alice/settings')['apiKey']);
    }

    public function testSupprimeLaCle(): void
    {
        $this->json('PUT', '/api/profiles/alice/api-key', ['apiKey' => 'cle-complete']);

        $this->json('DELETE', '/api/profiles/alice/api-key');

        self::assertResponseStatusCodeSame(204);
        self::assertNull($this->json('GET', '/api/profiles/alice/settings')['apiKey']);
    }

    public function testRefuseLesEcrituresVenuesDUnAutreSite(): void
    {
        $this->json('PUT', '/api/profiles/alice/api-key', ['apiKey' => 'cle-complete'], ['HTTP_ORIGIN' => 'https://ailleurs.example']);
        self::assertResponseStatusCodeSame(403);

        $this->json('DELETE', '/api/profiles/alice/api-key', null, ['HTTP_SEC_FETCH_SITE' => 'cross-site']);
        self::assertResponseStatusCodeSame(403);

        $this->client->request('PUT', '/api/profiles/alice/settings', server: ['CONTENT_TYPE' => 'text/plain'], content: '{}');
        self::assertResponseStatusCodeSame(415);
    }

    public function testProfilInconnu(): void
    {
        $this->json('GET', '/api/profiles/carole/settings');
        self::assertResponseStatusCodeSame(404);
    }
}
