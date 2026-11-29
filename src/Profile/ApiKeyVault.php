<?php

namespace App\Profile;

use App\Storage\Database;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Clé GW2 de chaque profil, chiffrée en base (XChaCha20-Poly1305, clé dérivée
 * d'APP_SECRET, liée au profil : recopiée ailleurs, elle ne se déchiffre plus).
 * Changer APP_SECRET rend les clés illisibles (à ressaisir), sans erreur. Le
 * compte et les droits, non secrets, sont en clair pour l'écran Réglages.
 * Même schéma que « Ma config » de homelab-dashboard.
 */
final readonly class ApiKeyVault
{
    private string $key;

    public function __construct(
        private Database $db,
        #[Autowire('%kernel.secret%')]
        #[\SensitiveParameter]
        string $secret,
    ) {
        $this->key = sodium_crypto_generichash('homelab-gw2/api-key', sodium_crypto_generichash($secret), \SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES);
    }

    public function get(string $profile): ?string
    {
        $statement = $this->db->pdo()->prepare('SELECT api_key_encrypted FROM profiles_settings WHERE profile = ?');
        $statement->execute([$profile]);
        $raw = base64_decode((string) $statement->fetchColumn(), true);
        if (false === $raw || \strlen($raw) <= \SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES) {
            return null;
        }
        $nonce = substr($raw, 0, \SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
        $plain = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt(substr($raw, \strlen($nonce)), self::context($profile), $nonce, $this->key);

        return false === $plain ? null : $plain;
    }

    /** @return array{account: string, permissions: list<string>, updatedAt: string}|null */
    public function describe(string $profile): ?array
    {
        $statement = $this->db->pdo()->prepare('SELECT api_key_account, api_key_permissions, api_key_updated_at FROM profiles_settings WHERE profile = ? AND api_key_encrypted IS NOT NULL');
        $statement->execute([$profile]);
        $row = $statement->fetch();

        return false === $row ? null : [
            'account' => (string) $row['api_key_account'],
            'permissions' => json_decode((string) $row['api_key_permissions'], true) ?: [],
            'updatedAt' => (string) $row['api_key_updated_at'],
        ];
    }

    /** @param list<string> $permissions */
    public function set(string $profile, #[\SensitiveParameter] string $apiKey, string $account, array $permissions, string $now): void
    {
        $nonce = random_bytes(\SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
        $cipher = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($apiKey, self::context($profile), $nonce, $this->key);
        $this->db->pdo()->prepare(<<<'SQL'
            INSERT INTO profiles_settings (profile, api_key_encrypted, api_key_account, api_key_permissions, api_key_updated_at)
            VALUES (?, ?, ?, ?, ?)
            ON CONFLICT (profile) DO UPDATE SET api_key_encrypted = excluded.api_key_encrypted, api_key_account = excluded.api_key_account,
                api_key_permissions = excluded.api_key_permissions, api_key_updated_at = excluded.api_key_updated_at
            SQL)->execute([$profile, base64_encode($nonce.$cipher), $account, json_encode($permissions), $now]);
    }

    public function remove(string $profile): void
    {
        $this->db->pdo()->prepare('UPDATE profiles_settings SET api_key_encrypted = NULL, api_key_account = NULL, api_key_permissions = NULL, api_key_updated_at = NULL WHERE profile = ?')
            ->execute([$profile]);
    }

    private static function context(string $profile): string
    {
        return $profile.'|gw2-api-key';
    }
}
