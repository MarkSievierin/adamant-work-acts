#!/bin/sh
# Recreates the separate test database and runs PHPUnit. Extra arguments go to PHPUnit.
# An old database would hide an edited migration: its version is already marked as applied.
set -e

php bin/console doctrine:database:drop --force --if-exists --quiet
php bin/console doctrine:database:create --quiet
php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration --quiet
# Migrations are written by hand: fail when they no longer match the entities.
php bin/console doctrine:schema:validate
exec php vendor/bin/phpunit "$@"
