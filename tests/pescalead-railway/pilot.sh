#!/usr/bin/env bash
set -euo pipefail
trap 'docker rm -f pescalead-app pescalead-db >/dev/null 2>&1 || true; docker network rm pescalead-net >/dev/null 2>&1 || true' EXIT
export MYSQL_ROOT_PASSWORD=$(openssl rand -hex 24)
export KRAYIN_INITIAL_PASSWORD=$(openssl rand -hex 24)
export APP_KEY=base64:$(openssl rand -base64 32)
export DB_PASSWORD="$MYSQL_ROOT_PASSWORD"
docker network create pescalead-net >/dev/null
docker run -d --name pescalead-db --network pescalead-net -e MYSQL_ROOT_PASSWORD -e MYSQL_ROOT_HOST=% -e MYSQL_DATABASE=krayin mysql:8.4 >/dev/null
for i in {1..40}; do
  if docker exec pescalead-db mysql --protocol=tcp -h 127.0.0.1 -uroot -p"$MYSQL_ROOT_PASSWORD" -e 'SELECT 1' >/dev/null 2>&1; then break; fi
  sleep 2
done
docker run -d --name pescalead-app --network pescalead-net \
  -e APP_KEY -e APP_ENV=production -e APP_URL=http://localhost -e DB_CONNECTION=mysql -e DB_HOST=pescalead-db \
  -e DB_DATABASE=krayin -e DB_USERNAME=root -e DB_PASSWORD -e KRAYIN_ADMIN_EMAIL=pilot@example.test -e KRAYIN_INITIAL_PASSWORD \
  -v "$PWD/tests/pescalead-railway:/pilot:ro" pescalead-pilot:ci >/dev/null
for i in {1..45}; do
  if docker logs pescalead-app 2>&1 | grep -Fq 'Krayin database ready.'; then break; fi
  if [[ $(docker inspect -f '{{.State.Running}}' pescalead-app) != true ]]; then docker logs pescalead-app; exit 1; fi
  sleep 2
done
docker logs pescalead-app 2>&1 | grep -F 'Krayin database ready.'
run() { docker exec pescalead-app "$@"; }
run php /pilot/pilot.php seed
run php artisan pescalead:instagram /tmp/pilot.json
run php /pilot/pilot.php check-dry
run php artisan pescalead:instagram /tmp/pilot.json --apply
run php /pilot/pilot.php check-first
run php artisan pescalead:instagram /tmp/pilot.json --apply
run php /pilot/pilot.php check-second
if run php artisan pescalead:instagram /tmp/pilot-conflict.json --apply; then echo 'Expected an existing-link conflict'; exit 1; fi
run php /pilot/pilot.php check-second
run php /pilot/pilot.php check-photo-write
dossier_output=$(run php /pilot/dossier.php)
printf '%s\n' "$dossier_output"
grep -Fq 'Ficha: Blade renderizado' <<< "$dossier_output"
node tests/pescalead-railway/grouped-tabs.cjs --docker
