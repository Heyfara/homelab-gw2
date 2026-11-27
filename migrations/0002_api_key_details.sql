-- Clé GW2 : description non secrète, pour l'écran Réglages (la clé reste chiffrée).
ALTER TABLE profiles_settings ADD COLUMN api_key_account TEXT;      -- nom du compte GW2 vérifié
ALTER TABLE profiles_settings ADD COLUMN api_key_permissions TEXT;  -- droits de la clé, JSON
ALTER TABLE profiles_settings ADD COLUMN api_key_updated_at TEXT;
