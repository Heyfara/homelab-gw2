<?php

namespace App\Stock;

use App\Profile\ApiKeyVault;

/** Stock d'un profil, ou null s'il n'a pas (ou plus) de clé lisible. */
final readonly class ProfileStock
{
    public function __construct(
        private ApiKeyVault $vault,
        private StockReader $reader,
    ) {
    }

    /** @throws \App\Gw2\InvalidApiKeyException clé refusée par l'API (supprimée sur le site GW2…) */
    public function get(string $profile, bool $refresh = false): ?Stock
    {
        $key = $this->vault->get($profile);
        $description = $this->vault->describe($profile);
        if (null === $key || null === $description) {
            return null;
        }

        return $this->reader->read($profile, $key, $description['permissions'], $refresh);
    }
}
