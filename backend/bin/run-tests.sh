#!/bin/sh
# Prepares the separate test database and runs PHPUnit. Extra arguments go to PHPUnit.
set -e

php bin/console doctrine:database:create --if-not-exists --quiet
php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration --quiet
# Migrations are written by hand: fail when they no longer match the entities.
php bin/console doctrine:schema:validate
exec php vendor/bin/phpunit "$@"
