#!/bin/sh
set -e

# Compose starts this container only after PostgreSQL is healthy.
php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration
php bin/console app:load-reference-data data/koshtorys.json data/komanda.json
php bin/console cache:warmup
# The previous container may have been stopped while the model was answering.
php bin/console app:fail-interrupted-runs

exec "$@"
