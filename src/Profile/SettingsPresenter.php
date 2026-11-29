<?php

namespace App\Profile;

use App\Gw2\Gw2Api;

/** JSON de l'écran Réglages ; la clé elle-même n'est jamais renvoyée. */
final readonly class SettingsPresenter
{
    public function __construct(
        private ProfileSettingsRepository $settings,
        private ApiKeyVault $vault,
    ) {
    }

    /** @return array<string, mixed> */
    public function present(string $profile): array
    {
        $settings = $this->settings->get($profile);
        $key = $this->vault->describe($profile);

        return [
            'stoneValue' => $settings->stoneValue,
            'crystalValue' => $settings->crystalValue,
            'priceMode' => $settings->priceMode->value,
            'apiKey' => null === $key ? null : [
                ...$key,
                'missing' => array_values(array_diff(Gw2Api::REQUIRED_PERMISSIONS, $key['permissions'])),
            ],
            'requiredPermissions' => Gw2Api::REQUIRED_PERMISSIONS,
        ];
    }
}
