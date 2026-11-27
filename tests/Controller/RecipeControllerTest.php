<?php

namespace App\Tests\Controller;

use App\Catalog\CatalogImporter;
use App\Gw2\Gw2Api;
use App\Storage\Database;
use App\Storage\Migrator;
use App\Tests\Http\FakeGw2Api;
use App\Tests\Storage\TestDatabase;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;

final class RecipeControllerTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function tearDown(): void
    {
        FakeGw2Api::$down = false;
        parent::tearDown();
    }

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $container = self::getContainer();
        @unlink($container->getParameter('kernel.cache_dir').'/gw2.sqlite');

        /** @var Database $db */
        $db = $container->get(Database::class);
        $container->get(Migrator::class)->migrate();
        $api = new MockHttpClient(static function (string $method, string $url): JsonMockResponse {
            parse_str((string) parse_url($url, \PHP_URL_QUERY), $query);

            return new JsonMockResponse(array_map(
                static fn (string $id): array => ['id' => (int) $id, 'name' => 'Objet '.$id, 'icon' => 'https://render/'.$id.'.png'],
                explode(',', $query['ids']),
            ));
        }, 'https://api.guildwars2.com');
        (new CatalogImporter($db, new Gw2Api($api)))->import(TestDatabase::catalog(), 'test');
        TestDatabase::observe($db, 'jute-scrap-to-wool-scrap', [50, 60, 70, 80, 90]);
    }

    public function testListeLesRecettesAvecLeurRendement(): void
    {
        $this->client->request('GET', '/api/recipes');

        self::assertResponseIsSuccessful();
        $recipes = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertCount(84, $recipes);

        $wool = $recipes[0];
        self::assertSame('jute-scrap-to-wool-scrap', $wool['id']);
        self::assertSame(['id' => 19739, 'name' => 'Objet 19739', 'icon' => 'https://render/19739.png', 'tier' => 2], $wool['output']);
        self::assertSame(['id' => 19718, 'name' => 'Objet 19718', 'icon' => 'https://render/19718.png', 'tier' => 1], $wool['input']);
        self::assertSame(250, $wool['inputQuantity']);
        self::assertSame('cloth-scrap', $wool['family']);
        self::assertSame('common', $wool['category']);
        self::assertSame('250x40', $wool['yieldGroup']);
        self::assertSame(['item' => ['id' => 20796, 'name' => 'Objet 20796', 'icon' => 'https://render/20796.png', 'tier' => null], 'quantity' => 1], $wool['ingredients'][3]);
        self::assertEquals(['source' => 'group', 'measures' => 5, 'guaranteed' => 40, 'p10' => 50, 'median' => 70, 'p90' => 90, 'mean' => 70.0], $wool['yield']);
    }

    public function testDistributionPourKPromotions(): void
    {
        $this->client->request('GET', '/api/recipes/jute-scrap-to-wool-scrap?promotions=10');

        self::assertResponseIsSuccessful();
        $data = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertSame('jute-scrap-to-wool-scrap', $data['recipe']['id']);
        self::assertSame(10, $data['distribution']['promotions']);
        self::assertSame(400, $data['distribution']['guaranteed']);
        self::assertGreaterThan(600, $data['distribution']['median']);
        self::assertLessThan(800, $data['distribution']['median']);
        self::assertSame(5000, array_sum(array_column($data['distribution']['histogram'], 'count')));
    }

    public function testRefuseUnNombreDePromotionsInvalideEtUneRecetteInconnue(): void
    {
        $this->client->request('GET', '/api/recipes/jute-scrap-to-wool-scrap?promotions=0');
        self::assertResponseStatusCodeSame(400);

        $this->client->request('GET', '/api/recipes/plume-to-aile');
        self::assertResponseStatusCodeSame(404);
    }

    public function testPrixDesIngredientsEtDuProduit(): void
    {
        $this->client->request('GET', '/api/recipes/jute-scrap-to-wool-scrap');

        $data = json_decode((string) $this->client->getResponse()->getContent(), true);
        // Achat 100 c, vente 120 c dans le faux carnet.
        self::assertSame(
            ['bestBuy' => 100, 'bestSell' => 120, 'sell' => ['instant' => 85, 'patient' => 101], 'buy' => ['instant' => 120, 'patient' => 101], 'fetchedAt' => $data['prices']['19718']['fetchedAt']],
            $data['prices']['19718'],
        );
        self::assertArrayHasKey('19739', $data['prices']);
        self::assertArrayHasKey('24273', $data['prices']);
        // Pierre philosophale : liée au compte, pas de prix.
        self::assertArrayNotHasKey('20796', $data['prices']);
        self::assertNull($data['pricesError']);
    }

    public function testSansAPILaRecetteResteLisible(): void
    {
        FakeGw2Api::$down = true;

        $this->client->request('GET', '/api/recipes/jute-scrap-to-wool-scrap');

        self::assertResponseIsSuccessful();
        $data = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertNull($data['prices']);
        self::assertStringContainsString('API not active', $data['pricesError']);
        self::assertSame(1, $data['distribution']['promotions']);
    }
}
