# Architecture

- `src/` : API Symfony, servie sous `/api/` par PHP-FPM derrière nginx.
- `assets/` : front React compilé par Vite dans `public/build/` ; nginx renvoie
  toute URL hors `/api/` et `/build/` vers `index.html` (routage côté client).
- `data/` : données publiques versionnées (sources brutes, recettes).
- Base SQLite : `var/data/gw2.sqlite` en dev, `GW2_DATABASE_PATH` en prod
  (dossier monté, propre à www-data, sauvegardé par le rôle `service-gw2`).

## Image de prod

`docker/php/entrypoint.sh`, au démarrage de PHP-FPM et en www-data : migrations,
puis import du catalogue (API GW2 ; en échec, le serveur démarre avec le
catalogue déjà en base) et du sondage Silveress, tous idempotents. Toute
commande lancée à la main dans le container passe aussi en www-data
(`docker exec -u www-data`), sinon les fichiers de la base changent de
propriétaire.

## Profils

`GW2_PROFILES` (« slug:Nom » séparés par des virgules) → `App\Profile\Profiles`,
exposés par `GET /api/profiles`. Pas de mot de passe, comme homelab-dashboard.
Le dernier profil choisi est retenu dans le navigateur (`localStorage`).

## Modules PHP

- `Catalog` : `data/recipes.yaml` → `Catalog` (objets, recettes) ; `CatalogImporter` le recopie en base avec les noms français.
- `Storage` : `Database` (PDO SQLite), `Migrator` (`migrations/*.sql`).
- `Gw2` : client de l'API officielle (`gw2.client`, `https://api.guildwars2.com`) ; `BackgroundRefresh` (relectures remises à `kernel.terminate`, une tâche par clé, verrou en cache entre workers, en-tête `X-Gw2-Refreshing` sur la réponse).
- `Silveress` : lecture et import du sondage de 2014.
- `Promotion` : `YieldRepository` (choix des mesures : recette ≥ 30, sinon groupe, sinon minimum), `Simulator` (5 000 tirages, graine dérivée de la recette et de k : résultats stables d'un affichage à l'autre), `RecipePresenter` (JSON).
- `Promotion\OptionCalculator` : vendre / promouvoir / enchaîner pour N exemplaires (`Valuation` : possédé au prix de vente, manquant au prix d'achat, pierres et cristaux à la valeur du profil). Promouvoir : quantiles de la valeur déduits de ceux de la distribution (valeur croissante). Enchaîner : les deux étapes simulées ensemble, tirage par tirage.
- `Profile` : `Profiles` (GW2_PROFILES), `ProfileSettingsRepository` (pierres, cristaux, mode de prix), `ApiKeyVault` (clé GW2 chiffrée XChaCha20-Poly1305, clé dérivée d'`APP_SECRET`, liée au profil ; compte et droits en clair). Écritures protégées contre les autres sites (`SameSiteWrites`, comme homelab-dashboard).
- `Stock` : `StockOverview` (« Mon stock » : carnets de tout le catalogue en un appel, puis une comparaison par matériau), `StockReader` (matériaux, banque, inventaire partagé, sacs, livraisons, coffres des guildes dirigées, éclats d’esprit ; source sautée si la clé n'a pas le droit ; frais 5 min par profil et par clé puis servi périmé et relu après la réponse, rafraîchissement forcé possible), `ProfileStock` (clé du profil → stock).
- `Observation\ObservationService` : saisies ; prix bruts figés dans `observation_prices`, profit recalculé à la lecture (règle de taxe modifiable).
- `Sales` : `SalesSync` (historique `/v2/commerce/transactions/history/sells` page par page via `Gw2Api::authenticatedPages` ; objets du catalogue seulement ; arrêt à la première page qui contient une vente connue), `SalesRepository` (résumé par matériau, net = quantité × `Fees::net(prix)`, date du dernier relevé).
- `Market` : `Fees` (taxes du comptoir), `OrderBook` (vente et achat dans les deux modes, en descendant le carnet), `Market` (carnets via `/v2/commerce/listings`, frais 5 min puis servis périmés jusqu'à un jour et relus après la réponse, un appel pour tous les objets à lire).

## API

| Route | Rôle |
|---|---|
| `GET /api/profiles` | profils |
| `GET /api/recipes` | recettes + rendement d'une promotion |
| `GET /api/recipes/{id}?promotions=k` | recette + distribution du total pour k promotions (1 à 1000) + prix |
| `GET`/`PUT /api/profiles/{slug}/settings` | réglages (la clé n'est jamais renvoyée) |
| `PUT`/`DELETE /api/profiles/{slug}/api-key` | clé GW2 : vérifiée par `/v2/tokeninfo` avant d'être enregistrée ; droits manquants signalés |
| `GET /api/profiles/{slug}/stock?refresh=1` | « Mon stock » : matériaux promouvables possédés, meilleure option, triés par gain ; 409 si la clé est refusée |
| `GET /api/profiles/{slug}/top?limit=5` | carte gw2-forge du dashboard : options qui rapportent plus que vendre, avec le chemin de la page |
| `GET`/`POST /api/profiles/{slug}/observations`, `PUT`/`DELETE …/{id}` | saisies de résultats (prix du moment figés, profit réel et prévu) |
| `GET /api/profiles/{slug}/materials/{id}/sales` | mes ventes réelles du matériau : totaux, 20 plus récentes, `tracked` (droit tradingpost), dernier relevé |
| `GET /api/profiles/{slug}/materials/{id}/options?quantity=N&promotions=k&mode=` | options pour N exemplaires (503 sans prix) |

## Commandes

`app:db:migrate`, `app:catalog:import` (appelle l'API GW2), `app:silveress:import`. En dev : `make db` les enchaîne.

`app:sales:sync` : relève les ventes de chaque profil qui a une clé avec le droit tradingpost (toutes les heures par Dagu en prod). Un profil en échec (clé refusée, API indisponible) n'empêche pas les autres ; code de sortie 1 pour l'alerte.

## Dépendances

| Paquet | Pourquoi |
|---|---|
| symfony/framework-bundle, runtime, dotenv, flex | socle |
| symfony/console | commandes d'import et de synchro (Dagu) |
| symfony/http-client | API GW2 |
| symfony/yaml | `data/recipes.yaml` |
| symfony/options-resolver | validation des entrées |
| symfony/clock | heure injectable : fraîcheur des prix (cache 5 min) testable sans attendre |
| phpunit, symfony/browser-kit (dev) | tests unitaires et fonctionnels |
| react, react-dom, vite, tailwindcss, vitest, testing-library | front et ses tests |

## Ressources graphiques

Pièces d'or, d'argent et de cuivre (`assets/ui/coins/`) : icônes du jeu reprises du wiki officiel (https://wiki.guildwars2.com/wiki/Coin), © ArenaNet, utilisées dans le cadre de ses conditions pour les contenus de fans (usage non commercial). Embarquées dans l'image : aucune requête vers le wiki à l'affichage. Les icônes d'objets viennent de `render.guildwars2.com` (champ `icon` de l'API).
