#!/bin/sh
# Deja la base lista antes de arrancar el servidor. El seeder no toca una base con datos.
set -e
php bin/migrate.php
php bin/seed.php
exec "$@"
