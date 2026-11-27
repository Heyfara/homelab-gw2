-- Schéma initial (docs/spec.md § 6). Montants en cuivres entiers, dates en ISO 8601 UTC.

-- Objets du catalogue (data/recipes.yaml), enrichis par l'API (nom français, icône).
CREATE TABLE items (
    id       INTEGER PRIMARY KEY,           -- id GW2
    name_en  TEXT NOT NULL,
    name_fr  TEXT,
    icon     TEXT,
    family   TEXT,                          -- NULL : lié au compte (pierre, cristal)
    category TEXT CHECK (category IN ('common', 'refined', 'fine')),
    tier     INTEGER CHECK (tier BETWEEN 1 AND 6),
    bound    INTEGER NOT NULL DEFAULT 0
);

CREATE TABLE recipes (
    id             TEXT PRIMARY KEY,        -- <départ>-to-<produit>
    output_item_id INTEGER NOT NULL REFERENCES items (id),
    input_item_id  INTEGER NOT NULL REFERENCES items (id),
    input_quantity INTEGER NOT NULL,
    minimum        INTEGER NOT NULL,
    category       TEXT NOT NULL,
    tier_from      INTEGER NOT NULL,
    yield_group    TEXT NOT NULL,           -- <départ>x<minimum>, ex. 250x40
    source_ref     TEXT NOT NULL
);

CREATE TABLE recipe_ingredients (
    recipe_id TEXT NOT NULL REFERENCES recipes (id) ON DELETE CASCADE,
    item_id   INTEGER NOT NULL REFERENCES items (id),
    quantity  INTEGER NOT NULL,
    position  INTEGER NOT NULL,
    PRIMARY KEY (recipe_id, item_id)
);

-- Rendements mesurés : sondage Silveress (2014) et saisies des profils.
CREATE TABLE observations (
    id              INTEGER PRIMARY KEY,
    recipe_id       TEXT NOT NULL REFERENCES recipes (id),
    profile         TEXT,                   -- NULL pour silveress-2014
    promotions      INTEGER NOT NULL CHECK (promotions >= 1),
    quantity_total  INTEGER NOT NULL CHECK (quantity_total >= 0),
    observed_at     TEXT NOT NULL,
    source          TEXT NOT NULL,          -- silveress-2014 | <profil>
    source_ref      TEXT,                   -- import : fichier:ligne, pour rejouer sans doublon
    price_mode      TEXT CHECK (price_mode IN ('instant', 'patient')),
    stone_value     INTEGER,
    crystal_value   INTEGER,
    expected_median INTEGER,                -- profit prévu au moment de la saisie
    UNIQUE (source, source_ref)
);
CREATE INDEX observations_recipe ON observations (recipe_id);

-- Prix bruts du moment, figés à la saisie.
CREATE TABLE observation_prices (
    observation_id INTEGER NOT NULL REFERENCES observations (id) ON DELETE CASCADE,
    item_id        INTEGER NOT NULL REFERENCES items (id),
    role           TEXT NOT NULL CHECK (role IN ('input', 'output')),
    quantity       INTEGER NOT NULL,
    buy_price      INTEGER,
    sell_price     INTEGER,
    PRIMARY KEY (observation_id, item_id, role)
);

-- Ventes réelles au comptoir (/v2/commerce/transactions/history/sells).
CREATE TABLE sales (
    id        INTEGER PRIMARY KEY,          -- id de transaction GW2
    profile   TEXT NOT NULL,
    item_id   INTEGER NOT NULL REFERENCES items (id),
    quantity  INTEGER NOT NULL,
    price     INTEGER NOT NULL,             -- prix unitaire brut
    created   TEXT NOT NULL,
    purchased TEXT NOT NULL
);
CREATE INDEX sales_profile_item ON sales (profile, item_id);

CREATE TABLE profiles_settings (
    profile           TEXT PRIMARY KEY,
    api_key_encrypted TEXT,
    stone_value       INTEGER NOT NULL DEFAULT 0,
    crystal_value     INTEGER NOT NULL DEFAULT 0,
    price_mode        TEXT NOT NULL DEFAULT 'instant' CHECK (price_mode IN ('instant', 'patient'))
);
