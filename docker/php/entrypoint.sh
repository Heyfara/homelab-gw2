#!/bin/sh
set -e

# nginx (container partagé) sert les fichiers statiques : on lui copie le
# dossier public/ de cette image dans le dossier monté PUBLIC_EXPORT_DIR.
# Une nouvelle image remplace ainsi aussi le front, sans étape de plus.
if [ -n "$PUBLIC_EXPORT_DIR" ]; then
    rm -rf "$PUBLIC_EXPORT_DIR/build"
    cp -R /app/public/. "$PUBLIC_EXPORT_DIR/"
fi

# Au démarrage du serveur seulement (pas pour un `docker run … bin/console`) :
# base à jour, puis catalogue et sondage Silveress réimportés. Les trois sont
# idempotents. En www-data, comme les workers : la base, son -wal et son -shm
# doivent leur appartenir. Le catalogue lit l'API GW2 (noms français) : en
# échec, le serveur démarre quand même avec le catalogue déjà en base.
if [ "$1" = "php-fpm" ]; then
    as_www() { su -s /bin/sh www-data -c "$*"; }
    as_www bin/console app:db:migrate --no-interaction
    as_www bin/console app:catalog:import --no-interaction \
        || echo "gw2-entrypoint : import du catalogue en échec, catalogue précédent conservé" >&2
    as_www bin/console app:silveress:import --no-interaction
fi

exec docker-php-entrypoint "$@"
