#!/bin/sh
set -e

# Compose starts this container only after PostgreSQL is healthy.
php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration
php bin/console cache:warmup

exec "$@"
