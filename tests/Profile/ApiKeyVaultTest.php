<?php

namespace App\Tests\Profile;

use App\Profile\ApiKeyVault;
use App\Storage\Database;
use App\Storage\Migrator;
use PHPUnit\Framework\TestCase;

final class ApiKeyVaultTest extends TestCase
{
    private Database $db;

    protected function setUp(): void
    {
        $this->db = Database::inMemory();
        (new Migrator($this->db, \dirname(__DIR__, 2).'/migrations'))->migrate();
    }

    public function testChiffreEtRelitLaCle(): void
    {
        $vault = new ApiKeyVault($this->db, 'secret-de-test');

        self::assertNull($vault->get('alice'));
        $vault->set('alice', 'CLE-ALICE', 'Alice.1234', ['account', 'wallet'], '2026-11-27T19:00:00+00:00');

        self::assertSame('CLE-ALICE', $vault->get('alice'));
        self::assertSame(['account' => 'Alice.1234', 'permissions' => ['account', 'wallet'], 'updatedAt' => '2026-11-27T19:00:00+00:00'], $vault->describe('alice'));
        $stored = $this->db->pdo()->query("SELECT api_key_encrypted FROM profiles_settings WHERE profile = 'alice'")->fetchColumn();
        self::assertStringNotContainsString('CLE-ALICE', base64_decode($stored));
    }

    public function testUneCleRecopieeDansUnAutreProfilNeSeDechiffrePas(): void
    {
        $vault = new ApiKeyVault($this->db, 'secret-de-test');
        $vault->set('alice', 'CLE-ALICE', 'Alice.1234', [], '2026-11-27T19:00:00+00:00');
        $this->db->pdo()->exec("INSERT INTO profiles_settings (profile, api_key_encrypted) SELECT 'bob', api_key_encrypted FROM profiles_settings WHERE profile = 'alice'");

        self::assertNull($vault->get('bob'));
    }

    public function testAutreAppSecretCleIllisible(): void
    {
        (new ApiKeyVault($this->db, 'secret-de-test'))->set('alice', 'CLE-ALICE', 'Alice.1234', [], '2026-11-27T19:00:00+00:00');

        self::assertNull((new ApiKeyVault($this->db, 'autre-secret'))->get('alice'));
    }

    public function testSupprimeLaCleEnGardantLesReglages(): void
    {
        $vault = new ApiKeyVault($this->db, 'secret-de-test');
        $this->db->pdo()->exec("INSERT INTO profiles_settings (profile, stone_value) VALUES ('alice', 30)");
        $vault->set('alice', 'CLE-ALICE', 'Alice.1234', [], '2026-11-27T19:00:00+00:00');

        $vault->remove('alice');

        self::assertNull($vault->get('alice'));
        self::assertNull($vault->describe('alice'));
        self::assertSame(30, $this->db->pdo()->query("SELECT stone_value FROM profiles_settings WHERE profile = 'alice'")->fetchColumn());
    }
}
