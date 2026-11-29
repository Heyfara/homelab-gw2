<?php

namespace App\Tests\Controller;

use App\Storage\Migrator;
use App\Tests\Http\FakeGw2Api;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Les erreurs de /api sortent en JSON { detail } : le front les lit comme le reste. */
final class ApiErrorsTest extends WebTestCase
{
    protected function tearDown(): void
    {
        FakeGw2Api::$down = false;
        parent::tearDown();
    }

    public function testErreurHttpEnJson(): void
    {
        $client = self::createClient();
        $client->request('GET', '/api/profiles/carole/stock');

        self::assertResponseStatusCodeSame(404);
        self::assertResponseHeaderSame('Content-Type', 'application/json');
        self::assertSame(['detail' => 'Profil « carole » inconnu.'], json_decode((string) $client->getResponse()->getContent(), true));
    }

    public function testApiGw2IndisponibleEnJson(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        $container = self::getContainer();
        @unlink($container->getParameter('kernel.cache_dir').'/gw2.sqlite');
        $container->get(Migrator::class)->migrate();
        FakeGw2Api::$down = true;
        $client->request('GET', '/api/profiles/alice/materials/24342/options?quantity=500');

        self::assertResponseStatusCodeSame(503);
        $detail = json_decode((string) $client->getResponse()->getContent(), true)['detail'];
        self::assertStringStartsWith('API GW2 indisponible', $detail);
    }

    public function testHorsApiPageHtml(): void
    {
        $client = self::createClient();
        $client->request('GET', '/api-inexistante');

        self::assertResponseStatusCodeSame(404);
        self::assertStringNotContainsString('application/json', (string) $client->getResponse()->headers->get('Content-Type'));
    }
}
