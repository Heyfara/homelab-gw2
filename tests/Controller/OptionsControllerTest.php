<?php

namespace App\Tests\Controller;

use App\Catalog\CatalogImporter;
use App\Gw2\Gw2Api;
use App\Market\PriceMode;
use App\Profile\ApiKeyVault;
use App\Profile\ProfileSettings;
use App\Profile\ProfileSettingsRepository;
use App\Storage\Database;
use App\Storage\Migrator;
use App\Tests\Http\FakeGw2Api;
use App\Tests\Storage\TestDatabase;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;

final class OptionsControllerTest extends WebTestCase
{
    private KernelBrowser $client;
    private Database $db;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        $container = self::getContainer();
        @unlink($container->getParameter('kernel.cache_dir').'/gw2.sqlite');
        $this->db = $container->get(Database::class);
        $container->get(Migrator::class)->migrate();
        (new CatalogImporter($this->db, new Gw2Api(new MockHttpClient(new JsonMockResponse([]), 'https://api.guildwars2.com'))))
            ->import(TestDatabase::catalog(), 'test');
        TestDatabase::observe($this->db, 'bone-chip-to-bone-shard', array_fill(0, 30, 20));
    }

    protected function tearDown(): void
    {
        FakeGw2Api::$down = false;
        parent::tearDown();
    }

    /** @return array<string, mixed> */
    private function get(string $url): array
    {
        $this->client->request('GET', $url);

        return json_decode((string) $this->client->getResponse()->getContent(), true);
    }

    public function testComparerLesOptions(): void
    {
        $data = $this->get('/api/profiles/alice/materials/24342/options?quantity=500');

        self::assertResponseIsSuccessful();
        self::assertSame(['id' => 24342, 'name' => 'Bone Chip', 'icon' => null, 'tier' => 1], $data['material']);
        self::assertSame(500, $data['quantity']);
        self::assertSame('instant', $data['mode']);
        self::assertSame(['sell', 'promote', 'chain'], array_column($data['options'], 'kind'));
        self::assertSame(0, $data['recommended']);

        $promote = $data['options'][1];
        self::assertSame('bone-chip-to-bone-shard', $promote['recipes'][0]['id']);
        self::assertSame('Bone Shard', $promote['recipes'][0]['output']['name']);
        self::assertSame(10, $promote['promotions']);
        self::assertSame(9800, $promote['value']['median']);
        self::assertSame(9800 - 42500, $promote['gain']['median']);
        self::assertSame(['item' => ['id' => 24343, 'name' => 'Bone Shard', 'icon' => null, 'tier' => 2], 'quantity' => 10, 'cost' => 1200], $promote['purchases'][0]);
        self::assertSame(10, $promote['bound'][0]['quantity']);
        self::assertTrue($promote['riskierThanSelling']);
        self::assertSame(4, $data['options'][2]['secondPromotions']['median']);
    }

    public function testReglagesDuProfilEtModeChoisi(): void
    {
        (new ProfileSettingsRepository($this->db))->save('alice', new ProfileSettings(100, 0, PriceMode::Patient));

        $patient = $this->get('/api/profiles/alice/materials/24342/options?quantity=500');
        self::assertSame('patient', $patient['mode']);

        $instant = $this->get('/api/profiles/alice/materials/24342/options?quantity=500&mode=instant');
        self::assertSame(9800 - 1000, $instant['options'][1]['value']['median']);
    }

    public function testErreurs(): void
    {
        $this->client->request('GET', '/api/profiles/carole/materials/24342/options?quantity=500');
        self::assertResponseStatusCodeSame(404);

        $this->client->request('GET', '/api/profiles/alice/materials/20796/options?quantity=500');
        self::assertResponseStatusCodeSame(404);

        $this->client->request('GET', '/api/profiles/alice/materials/24342/options?quantity=0');
        self::assertResponseStatusCodeSame(400);

        $this->client->request('GET', '/api/profiles/alice/materials/24342/options?quantity=500&mode=vite');
        self::assertResponseStatusCodeSame(400);

        FakeGw2Api::$down = true;
        $this->client->request('GET', '/api/profiles/alice/materials/24342/options?quantity=500');
        self::assertResponseStatusCodeSame(503);
    }

    public function testAvecUneCleLeStockCompte(): void
    {
        self::getContainer()->get(ApiKeyVault::class)->set('alice', 'cle-complete', 'Alice.1234', FakeGw2Api::KEYS['cle-complete'], '2026-11-27T19:00:00+00:00');

        $data = $this->get('/api/profiles/alice/materials/24342/options?quantity=500');

        self::assertResponseIsSuccessful();
        self::assertSame(610, $data['owned']);
        self::assertSame(['materials' => 500, 'bank' => 100, 'characters' => 2, 'delivery' => 8], $data['ownedSources']);
        self::assertNotNull($data['stockFetchedAt']);
        // Les 50 poussières du compte ne sont plus à acheter : elles comptent à leur prix de vente (50 × 85).
        $promote = $data['options'][1];
        self::assertSame([24343], array_map(static fn ($p) => $p['item']['id'], $promote['purchases']));
        self::assertSame(17000 - 1200 - 50 * 85, $promote['value']['median']);
    }

    public function testSansCleLeStockEstInconnu(): void
    {
        $data = $this->get('/api/profiles/alice/materials/24342/options?quantity=500');

        self::assertNull($data['owned']);
        self::assertNull($data['ownedSources']);
        self::assertNull($data['stockFetchedAt']);
    }
}
