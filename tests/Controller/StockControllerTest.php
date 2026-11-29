<?php

namespace App\Tests\Controller;

use App\Catalog\CatalogImporter;
use App\Gw2\Gw2Api;
use App\Profile\ApiKeyVault;
use App\Storage\Migrator;
use App\Tests\Http\FakeGw2Api;
use App\Tests\Storage\TestDatabase;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;

/**
 * Faux compte (FakeGw2Api) : 610 bouts d'os, 50 poussières scintillantes,
 * 3 pierres philosophales. Faux prix : achat 100 c, vente 120 c.
 */
final class StockControllerTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        $container = self::getContainer();
        @unlink($container->getParameter('kernel.cache_dir').'/gw2.sqlite');
        $container->get(Migrator::class)->migrate();
        $db = $container->get(\App\Storage\Database::class);
        (new CatalogImporter($db, new Gw2Api(new MockHttpClient(new JsonMockResponse([]), 'https://api.guildwars2.com'))))
            ->import(TestDatabase::catalog(), 'test');
        // Bouts d'os très rentables : 60 éclats par promotion.
        TestDatabase::observe($db, 'bone-chip-to-bone-shard', array_fill(0, 30, 60));
    }

    /** @return array<string, mixed> */
    private function get(string $url): array
    {
        $this->client->request('GET', $url);

        return json_decode((string) $this->client->getResponse()->getContent(), true);
    }

    private function withKey(): void
    {
        self::getContainer()->get(ApiKeyVault::class)->set('alice', 'cle-complete', 'Alice.1234', FakeGw2Api::KEYS['cle-complete'], '2026-11-27T19:00:00+00:00');
    }

    public function testSansCle(): void
    {
        $data = $this->get('/api/profiles/alice/stock');

        self::assertResponseIsSuccessful();
        self::assertFalse($data['hasKey']);
        self::assertSame([], $data['materials']);
    }

    public function testMatieresPromouvablesTrieesParGain(): void
    {
        $this->withKey();

        $data = $this->get('/api/profiles/alice/stock');

        self::assertTrue($data['hasKey']);
        self::assertSame(120, $data['spiritShards']);
        self::assertMatchesRegularExpression('/^\d{4}-\d\d-\d\dT/', $data['pricesFetchedAt']);
        self::assertSame([], $data['skipped']);
        self::assertSame([24342, 24273], array_map(static fn ($m) => $m['item']['id'], $data['materials']));

        $chips = $data['materials'][0];
        self::assertSame(610, $chips['quantity']);
        self::assertSame(['materials' => 500, 'bank' => 100, 'characters' => 2, 'delivery' => 8], $chips['sources']);
        self::assertContains($chips['best']['kind'], ['promote', 'chain']);
        self::assertSame('Bone Shard', $chips['best']['outputs'][0]['name']);
        self::assertGreaterThan(0, $chips['best']['gain']);
        self::assertSame(600, $chips['best']['inputUsed'], '12 promotions de 50');
        self::assertGreaterThan(0, $chips['best']['outputQuantity']);
        self::assertSame(610 * 85, $chips['sellValue']);

        // 50 poussières : pas assez pour une promotion (250) → vendre.
        self::assertSame('sell', $data['materials'][1]['best']['kind']);
        self::assertSame(0, $data['materials'][1]['best']['gain']);

        self::assertSame([['item' => ['id' => 20796, 'name' => "Philosopher's Stone", 'icon' => null, 'tier' => null], 'quantity' => 3]], $data['bound']);
    }

    public function testRafraichissementApresLaReponseSignale(): void
    {
        $refresh = self::getContainer()->get(\App\Gw2\BackgroundRefresh::class);
        $runs = [];
        $refresh->defer('test', static function () use (&$runs): void { $runs[] = 'fait'; });

        $this->client->request('GET', '/api/profiles');

        self::assertResponseHeaderSame(\App\Gw2\BackgroundRefresh::HEADER, '1');
        self::assertSame(['fait'], $runs, 'lancé à kernel.terminate');

        $this->client->request('GET', '/api/profiles');
        self::assertResponseNotHasHeader(\App\Gw2\BackgroundRefresh::HEADER);
    }

    /**
     * En test, le cache mémoire est vidé entre deux requêtes (réinitialisation
     * des services) : la mise en cache est testée dans StockReaderTest, ici
     * seulement le paramètre.
     */
    public function testRafraichirRelitLeCompte(): void
    {
        $this->withKey();
        $calls = FakeGw2Api::$accountCalls;

        $data = $this->get('/api/profiles/alice/stock?refresh=1');

        self::assertResponseIsSuccessful();
        self::assertTrue($data['hasKey']);
        self::assertGreaterThan($calls, FakeGw2Api::$accountCalls);
    }

    public function testMeilleuresOptionsPourLeDashboard(): void
    {
        $this->withKey();

        $data = $this->get('/api/profiles/alice/top?limit=5');

        self::assertResponseIsSuccessful();
        // Seules les options qui rapportent plus que vendre.
        self::assertCount(1, $data['items']);
        self::assertSame(24342, $data['items'][0]['item']['id']);
        self::assertSame('/alice/materiau/24342?quantite=610', $data['items'][0]['path']);
        self::assertGreaterThan(0, $data['items'][0]['gain']);
    }

    public function testCleRefuseeSignalee(): void
    {
        self::getContainer()->get(ApiKeyVault::class)->set('alice', 'cle-supprimee', 'Alice.1234', FakeGw2Api::KEYS['cle-complete'], '2026-11-27T19:00:00+00:00');

        $data = $this->get('/api/profiles/alice/stock');

        self::assertResponseStatusCodeSame(409);
        self::assertStringContainsString('Réglages', $data['detail']);
    }
}
