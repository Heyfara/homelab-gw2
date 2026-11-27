<?php

namespace App\Tests\Controller;

use App\Catalog\CatalogImporter;
use App\Gw2\Gw2Api;
use App\Storage\Database;
use App\Storage\Migrator;
use App\Tests\Storage\TestDatabase;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;

final class ObservationControllerTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        $container = self::getContainer();
        @unlink($container->getParameter('kernel.cache_dir').'/gw2.sqlite');
        $container->get(Migrator::class)->migrate();
        $db = $container->get(Database::class);
        (new CatalogImporter($db, new Gw2Api(new MockHttpClient(new JsonMockResponse([]), 'https://api.guildwars2.com'))))
            ->import(TestDatabase::catalog(), 'test');
        TestDatabase::observe($db, 'bone-chip-to-bone-shard', array_fill(0, 30, 20), source: 'silveress-2014');
    }

    /** @return array<mixed>|null */
    private function json(string $method, string $url, ?array $body = null, array $headers = []): ?array
    {
        $this->client->request($method, $url, server: ['CONTENT_TYPE' => 'application/json', ...$headers], content: null === $body ? null : json_encode($body));

        return json_decode((string) $this->client->getResponse()->getContent(), true);
    }

    public function testSaisirListerModifierSupprimer(): void
    {
        $created = $this->json('POST', '/api/profiles/alice/observations', ['recipeId' => 'bone-chip-to-bone-shard', 'promotions' => 2, 'quantity' => 50]);
        self::assertResponseStatusCodeSame(201);
        self::assertSame(50, $created['quantity']);
        self::assertSame('Bone Shard', $created['recipe']['output']['name']);
        self::assertSame(10 * 85, $created['luck']);

        $list = $this->json('GET', '/api/profiles/alice/observations');
        self::assertSame([$created['id']], array_column($list, 'id'));

        $updated = $this->json('PUT', '/api/profiles/alice/observations/'.$created['id'], ['promotions' => 2, 'quantity' => 45]);
        self::assertResponseIsSuccessful();
        self::assertSame(45, $updated['quantity']);

        $this->json('DELETE', '/api/profiles/alice/observations/'.$created['id']);
        self::assertResponseStatusCodeSame(204);
        self::assertSame([], $this->json('GET', '/api/profiles/alice/observations'));
    }

    public function testRefus(): void
    {
        $data = $this->json('POST', '/api/profiles/alice/observations', ['recipeId' => 'bone-chip-to-bone-shard', 'promotions' => 2, 'quantity' => 10]);
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('au moins 14', $data['detail']);

        $this->json('POST', '/api/profiles/alice/observations', ['recipeId' => 'plume-to-aile', 'promotions' => 1, 'quantity' => 10]);
        self::assertResponseStatusCodeSame(422);

        $this->json('POST', '/api/profiles/alice/observations', ['recipeId' => 'bone-chip-to-bone-shard', 'promotions' => 1, 'quantity' => 20], ['HTTP_SEC_FETCH_SITE' => 'cross-site']);
        self::assertResponseStatusCodeSame(403);

        $created = $this->json('POST', '/api/profiles/alice/observations', ['recipeId' => 'bone-chip-to-bone-shard', 'promotions' => 1, 'quantity' => 20]);
        $this->json('DELETE', '/api/profiles/bob/observations/'.$created['id']);
        self::assertResponseStatusCodeSame(404);
    }
}
