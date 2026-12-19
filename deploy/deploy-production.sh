#!/usr/bin/env bash
#
# Despliegue de Overshark en produccion (https://overshark.com.pe, Nginx + PHP-FPM).
# Lo ejecuta Jenkins por SSH (ver Jenkinsfile):
#   sudo flock -w 1800 /var/lock/overshark-production.lock /usr/local/sbin/deploy-overshark <sha> <tar de public/build>
#
# Instalacion inicial en el servidor:
#   install -o root -g root -m 750 <checkout>/deploy/deploy-production.sh /usr/local/sbin/deploy-overshark
# Si el checkout no esta en /var/www/Overshark-Web, crear /etc/default/overshark-deploy con:
#   DEPLOY_ROOT=/ruta/del/checkout
#
# La tienda no entra en mantenimiento: asi no se rechazan pedidos ni avisos de pago durante el despliegue.

set -Eeuo pipefail

DEPLOY_ROOT="/var/www/Overshark-Web"
APP_USER="www-data"
SITE_URL="https://overshark.com.pe"
if [[ -f /etc/default/overshark-deploy ]]; then
  # shellcheck disable=SC1091
  source /etc/default/overshark-deploy
fi
readonly DEPLOY_ROOT APP_USER SITE_URL
readonly BUILD_NEXT="${DEPLOY_ROOT}/.build-next"
readonly BUILD_PREV="${DEPLOY_ROOT}/.build-prev"
readonly RELEASE_SHA="${1:-}"
readonly RELEASE_ARCHIVE="${2:-}"

if [[ "${EUID}" -ne 0 ]]; then
  echo "Este script debe ejecutarse mediante sudo." >&2
  exit 1
fi

if [[ ! "${RELEASE_SHA}" =~ ^[0-9a-f]{40}$ ]]; then
  echo "SHA de despliegue invalido." >&2
  exit 1
fi

case "${RELEASE_ARCHIVE}" in
  /tmp/overshark-build-*.tar.gz) ;;
  *)
    echo "Ruta de artefacto invalida." >&2
    exit 1
    ;;
esac

if [[ ! -f "${RELEASE_ARCHIVE}" ]]; then
  echo "No se encontro el artefacto ${RELEASE_ARCHIVE}." >&2
  exit 1
fi

cd "${DEPLOY_ROOT}"

if ! git diff --quiet || ! git diff --cached --quiet; then
  echo "El servidor tiene cambios rastreados sin confirmar; se cancela el despliegue." >&2
  git status --short >&2
  exit 1
fi

git fetch origin main
git cat-file -e "${RELEASE_SHA}^{commit}"

if ! git merge-base --is-ancestor "${RELEASE_SHA}" origin/main; then
  echo "El commit solicitado no pertenece a origin/main." >&2
  exit 1
fi

# Assets nuevos, preparados antes de tocar el codigo.
rm -rf "${BUILD_NEXT}"
mkdir -p "${BUILD_NEXT}"
tar -xzf "${RELEASE_ARCHIVE}" -C "${BUILD_NEXT}"

if [[ ! -f "${BUILD_NEXT}/manifest.json" ]]; then
  echo "El artefacto no contiene manifest.json." >&2
  exit 1
fi

# Se conservan los assets anteriores: las paginas ya abiertas o cacheadas siguen cargando sus archivos.
if [[ -d public/build/assets ]]; then
  mkdir -p "${BUILD_NEXT}/assets"
  cp -an public/build/assets/. "${BUILD_NEXT}/assets/"
fi

git checkout main
git merge --ff-only "${RELEASE_SHA}"

# Codigo y assets cambian casi a la vez: las vistas nuevas piden archivos del manifest nuevo.
rm -rf "${BUILD_PREV}"
if [[ -d public/build ]]; then
  mv public/build "${BUILD_PREV}"
fi
mv "${BUILD_NEXT}" public/build

COMPOSER_ALLOW_SUPERUSER=1 composer install \
  --no-dev \
  --no-interaction \
  --prefer-dist \
  --optimize-autoloader \
  --no-progress

php artisan migrate --force

if [[ ! -e public/storage && ! -L public/storage ]]; then
  php artisan storage:link
fi

php artisan optimize
php artisan queue:restart

chown -R "${APP_USER}:${APP_USER}" storage bootstrap/cache public/build
# Sin tocar los .gitignore rastreados: un chmod sobre ellos cambia el modo en git
# y el siguiente despliegue se cancelaria por "cambios rastreados sin confirmar".
find storage bootstrap/cache -mindepth 1 ! -name '.gitignore' -exec chmod ug+rwX {} +

# OPcache: PHP-FPM debe leer el codigo nuevo.
for fpm in $(systemctl list-units --type=service --state=running --no-legend 'php*-fpm.service' | awk '{print $1}'); do
  systemctl reload "${fpm}"
done

code="$(curl --silent --output /dev/null --write-out '%{http_code}' --max-time 30 "${SITE_URL}/" || true)"
if [[ "${code}" != "200" ]]; then
  echo "La tienda respondio ${code} tras el despliegue; revisar storage/logs/laravel.log." >&2
  exit 1
fi

# La version nueva del script queda instalada para el siguiente despliegue.
install -o root -g root -m 750 \
  "${DEPLOY_ROOT}/deploy/deploy-production.sh" \
  /usr/local/sbin/deploy-overshark

rm -rf "${BUILD_PREV}"
rm -f -- "${RELEASE_ARCHIVE}"

echo "Overshark desplegado en ${RELEASE_SHA}."
