#!/bin/sh
# Arranca MariaDB dentro del contenedor, carga los datos de ejemplo y después el servidor web.
set -e

mkdir -p /run/mysqld
chown mysql:mysql /run/mysqld
mariadbd --user=mysql &

tries=0
until mariadb-admin ping --silent 2>/dev/null; do
    tries=$((tries + 1))
    [ "$tries" -lt 120 ] || { echo 'MariaDB no arrancó.' >&2; exit 1; }
    sleep 1
done

# La base solo escucha dentro del contenedor, así que esta contraseña no protege nada.
mariadb -e "
    CREATE DATABASE IF NOT EXISTS turnos CHARACTER SET utf8mb4;
    CREATE USER IF NOT EXISTS 'turnos'@'127.0.0.1' IDENTIFIED BY 'turnos';
    GRANT ALL ON turnos.* TO 'turnos'@'127.0.0.1';
"
php bin/seed.php --fresh

# Deshace lo que hayan cambiado los visitantes y vuelve a centrar los turnos en la fecha actual.
(
    while sleep "${DEMO_RESET_SECONDS:-21600}"; do
        php bin/seed.php --fresh || echo 'No se pudo reiniciar la demo.' >&2
    done
) &

# Render indica en PORT el puerto donde espera la aplicación.
sed -i "s/^Listen .*/Listen ${PORT}/" /etc/apache2/ports.conf
sed -i "s/<VirtualHost \*:[0-9]*>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf

exec "$@"
