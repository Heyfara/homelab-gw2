-- Dernier relevé des ventes réussi (app:sales:sync), affiché au détail d'un matériau.
ALTER TABLE profiles_settings ADD COLUMN sales_synced_at TEXT;
