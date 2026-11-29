<?php

namespace App\Tests\Profile;

use App\Market\PriceMode;
use App\Profile\ProfileSettings;
use App\Profile\ProfileSettingsRepository;
use App\Storage\Database;
use App\Storage\Migrator;
use PHPUnit\Framework\TestCase;

final class ProfileSettingsRepositoryTest extends TestCase
{
    public function testValeursParDefautPuisEnregistrees(): void
    {
        $db = Database::inMemory();
        (new Migrator($db, \dirname(__DIR__, 2).'/migrations'))->migrate();
        $repository = new ProfileSettingsRepository($db);

        self::assertEquals(new ProfileSettings(0, 0, PriceMode::Instant), $repository->get('alice'));

        $repository->save('alice', new ProfileSettings(30, 120, PriceMode::Patient));

        self::assertEquals(new ProfileSettings(30, 120, PriceMode::Patient), $repository->get('alice'));
        self::assertEquals(new ProfileSettings(0, 0, PriceMode::Instant), $repository->get('bob'));
    }
}
