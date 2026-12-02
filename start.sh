#!/bin/sh
set -eu

cd /var/www/html
a2dismod mpm_event mpm_worker
a2enmod mpm_prefork
apache2ctl -t

install -d -o www-data -g www-data \
    storage/app storage/app/public storage/framework/cache/data \
    storage/framework/sessions storage/framework/views storage/logs

php /usr/local/share/krayin/bootstrap.php

if [ ! -L public/storage ]; then
    php artisan storage:link --no-interaction
fi

exec /usr/bin/supervisord -c /etc/supervisor/supervisord.conf
