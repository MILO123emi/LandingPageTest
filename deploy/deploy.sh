#!/usr/bin/env bash
# Despliegue desde la Mac:  ./deploy/deploy.sh vitrina@SERVIDOR
# Compila los assets aquí (nunca en un servidor de 1 GB), sube el código con
# rsync y actualiza la app. No toca .env, storage/ ni la base de datos.
set -euo pipefail

REMOTE="${1:?Uso: deploy/deploy.sh usuario@servidor}"
APP_DIR="${APP_DIR:-/var/www/vitrina}"
cd "$(dirname "$0")/.."

if [[ "${SKIP_CHECKS:-0}" != "1" ]]; then
    echo "==> Tests"
    php artisan test --compact
fi

echo "==> Compilando assets"
npm run build

# La ruta escondida del login no puede quedar escrita en el JS público.
LOCAL_ADMIN_PATH="$(php artisan tinker --execute 'echo config("vitrina.admin_path");' 2>/dev/null)"
if [[ -n "$LOCAL_ADMIN_PATH" ]] && grep -rqF "${LOCAL_ADMIN_PATH}/" public/build; then
    echo "La ruta de login (${LOCAL_ADMIN_PATH}) quedó en public/build. Usa authRoutes() en lugar de Wayfinder." >&2
    exit 1
fi

echo "==> Subiendo código a ${REMOTE}:${APP_DIR}"
rsync -az --delete \
    --exclude='.git/' --exclude='.github/' --exclude='.idea/' --exclude='.superpowers/' \
    --exclude='.env' --exclude='.env.*' --exclude='.phpunit.result.cache' \
    --exclude='node_modules/' --exclude='vendor/' --exclude='tests/' \
    --exclude='/storage/' --exclude='/bootstrap/cache/*.php' \
    --exclude='/database/*.sqlite*' \
    --exclude='/content/' --exclude='/docs/' --exclude='*.md' \
    --exclude='/public/hot' --exclude='/public/storage' \
    --exclude='.DS_Store' --exclude='.agents/' --exclude='.claude/' --exclude='.codex/' \
    ./ "${REMOTE}:${APP_DIR}/"

echo "==> Actualizando la app en el servidor"
ssh "$REMOTE" "APP_DIR='${APP_DIR}' bash -s" <<'REMOTE_SCRIPT'
set -euo pipefail
cd "$APP_DIR"
mkdir -p storage/app/public storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache
composer install --no-dev --optimize-autoloader --no-interaction --quiet
if [[ ! -f .env ]]; then
    echo "Código subido. Falta crear .env (runbook, paso del .env); después vuelve a correr el despliegue."
    exit 0
fi
[[ -L public/storage ]] || php artisan storage:link
php artisan migrate --force
php artisan optimize
sudo /usr/bin/systemctl reload php8.4-fpm
php artisan about --only=environment
REMOTE_SCRIPT

echo "==> Listo"
