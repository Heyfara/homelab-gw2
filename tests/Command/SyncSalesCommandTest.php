<?php

namespace App\Tests\Command;

use App\Catalog\CatalogImporter;
use App\Gw2\Gw2Api;
use App\Profile\ApiKeyVault;
use App\Storage\Database;
use App\Storage\Migrator;
use App\Tests\Http\FakeGw2Api;
use App\Tests\Storage\TestDatabase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;

final class SyncSalesCommandTest extends KernelTestCase
{
    private CommandTester $tester;

    protected function setUp(): void
    {
        $kernel = self::bootKernel();
        $container = self::getContainer();
        @unlink($kernel->getCacheDir().'/gw2.sqlite');
        $container->get(Migrator::class)->migrate();
        (new CatalogImporter($container->get(Database::class), new Gw2Api(new MockHttpClient(new JsonMockResponse([]), 'https://api.guildwars2.com'))))
            ->import(TestDatabase::catalog(), 'test');
        FakeGw2Api::$sells = FakeGw2Api::defaultSells();
        $this->tester = new CommandTester((new Application($kernel))->find('app:sales:sync'));
    }

    private function db(): \PDO
    {
        return self::getContainer()->get(Database::class)->pdo();
    }

    public function testReleveChaqueProfilAvecCle(): void
    {
        self::getContainer()->get(ApiKeyVault::class)->set('alice', 'cle-complete', 'Alice.1234', FakeGw2Api::KEYS['cle-complete'], '2026-11-27T19:00:00+00:00');

        self::assertSame(0, $this->tester->execute([]));

        $display = $this->tester->getDisplay();
        self::assertStringContainsString('2 ventes ajoutées', $display);
        self::assertStringContainsString('pas de clé', $display, 'bob');
        self::assertSame(2, (int) $this->db()->query("SELECT COUNT(*) FROM sales WHERE profile = 'alice'")->fetchColumn());
        self::assertNotNull($this->db()->query("SELECT sales_synced_at FROM profiles_settings WHERE profile = 'alice'")->fetchColumn() ?: null);
    }

    public function testCleSansDroitTradingpost(): void
    {
        $permissions = array_values(array_diff(FakeGw2Api::KEYS['cle-complete'], ['tradingpost']));
        self::getContainer()->get(ApiKeyVault::class)->set('alice', 'cle-complete', 'Alice.1234', $permissions, '2026-11-27T19:00:00+00:00');

        self::assertSame(0, $this->tester->execute([]));
        self::assertStringContainsString('droit tradingpost', $this->tester->getDisplay());
        self::assertSame(0, (int) $this->db()->query('SELECT COUNT(*) FROM sales')->fetchColumn());
    }

    public function testCleRefuseeEchoue(): void
    {
        self::getContainer()->get(ApiKeyVault::class)->set('alice', 'cle-supprimee', 'Alice.1234', FakeGw2Api::KEYS['cle-complete'], '2026-11-27T19:00:00+00:00');
        self::getContainer()->get(ApiKeyVault::class)->set('bob', 'cle-complete', 'Bob.5678', FakeGw2Api::KEYS['cle-complete'], '2026-11-27T19:00:00+00:00');

        self::assertSame(1, $this->tester->execute([]), 'code d\'erreur pour l\'alerte Dagu');
        self::assertStringContainsString('Clé GW2 refusée', $this->tester->getDisplay());
        self::assertSame(2, (int) $this->db()->query("SELECT COUNT(*) FROM sales WHERE profile = 'bob'")->fetchColumn(), 'les autres profils sont relevés');
    }
}
