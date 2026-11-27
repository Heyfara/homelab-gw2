<?php

namespace App\Profile;

use App\Market\PriceMode;
use App\Storage\Database;

final readonly class ProfileSettingsRepository
{
    public function __construct(private Database $db)
    {
    }

    public function get(string $profile): ProfileSettings
    {
        $statement = $this->db->pdo()->prepare('SELECT stone_value, crystal_value, price_mode FROM profiles_settings WHERE profile = ?');
        $statement->execute([$profile]);
        $row = $statement->fetch();

        return false === $row
            ? ProfileSettings::defaults()
            : new ProfileSettings($row['stone_value'], $row['crystal_value'], PriceMode::from($row['price_mode']));
    }

    public function save(string $profile, ProfileSettings $settings): void
    {
        $this->db->pdo()->prepare(<<<'SQL'
            INSERT INTO profiles_settings (profile, stone_value, crystal_value, price_mode) VALUES (?, ?, ?, ?)
            ON CONFLICT (profile) DO UPDATE SET stone_value = excluded.stone_value,
                crystal_value = excluded.crystal_value, price_mode = excluded.price_mode
            SQL)->execute([$profile, $settings->stoneValue, $settings->crystalValue, $settings->priceMode->value]);
    }
}
