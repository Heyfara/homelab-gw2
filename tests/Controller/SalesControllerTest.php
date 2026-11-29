<?php

namespace App\Tests\Controller;

use App\Catalog\CatalogImporter;
use App\Gw2\Gw2Api;
use App\Profile\ApiKeyVault;
use App\Sales\SalesSync;
use App\Storage\Database;
use App\Storage\Migrator;
use App\Tests\Http\FakeGw2Api;
use App\Tests\Storage\TestDatabase;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;

final class SalesControllerTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        $container = self::getContainer();
        @unlink($container->getParameter('kernel.cache_dir').'/gw2.sqlite');
        $container->get(Migrator::class)->migrate();
        (new CatalogImporter($container->get(Database::class), new Gw2Api(new MockHttpClient(new JsonMockResponse([]), 'https://api.guildwars2.com'))))
            ->import(TestDatabase::catalog(), 'test');
    }

    /** @return array<string, mixed> */
    private function get(string $url): array
    {
        $this->client->request('GET', $url);

        return json_decode((string) $this->client->getResponse()->getContent(), true);
    }

    public function testVentesDuMateriau(): void
    {
        $container = self::getContainer();
        $container->get(ApiKeyVault::class)->set('alice', 'cle-complete', 'Alice.1234', FakeGw2Api::KEYS['cle-complete'], '2026-11-27T19:00:00+00:00');
        FakeGw2Api::$sells = FakeGw2Api::defaultSells();
        $container->get(SalesSync::class)->sync('alice', 'cle-complete');
        $container->get(Database::class)->pdo()->exec("UPDATE profiles_settings SET sales_synced_at = '2026-11-27T20:00:00+00:00' WHERE profile = 'alice'");

        $data = $this->get('/api/profiles/alice/materials/24342/sales');

        self::assertResponseIsSuccessful();
        self::assertTrue($data['tracked']);
        self::assertSame('2026-11-27T20:00:00+00:00', $data['syncedAt']);
        self::assertSame(['count' => 1, 'quantity' => 10, 'gross' => 1200, 'net' => 1020], $data['totals']);
        self::assertSame(3003, $data['sales'][0]['id']);
    }

    public function testSansCleOuSansDroit(): void
    {
        $data = $this->get('/api/profiles/bob/materials/24342/sales');
        self::assertFalse($data['tracked']);
        self::assertNull($data['syncedAt']);
        self::assertSame([], $data['sales']);

        self::getContainer()->get(ApiKeyVault::class)->set('bob', 'cle-complete', 'Bob.5678', ['account', 'inventories'], '2026-11-27T19:00:00+00:00');
        self::assertFalse($this->get('/api/profiles/bob/materials/24342/sales')['tracked']);
    }

    public function testInconnus(): void
    {
        $this->client->request('GET', '/api/profiles/zoe/materials/24342/sales');
        self::assertResponseStatusCodeSame(404);
        $this->client->request('GET', '/api/profiles/alice/materials/12345/sales');
        self::assertResponseStatusCodeSame(404);
    }
}
