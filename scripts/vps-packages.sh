#!/usr/bin/env bash
# deploy-packages.sh tarafından sunucuda koşar: yeni paketleri .yeni altında kurar, yan portta dener, geçer; sorun olursa geri döner.
export LC_ALL=C
set -Eeuo pipefail
umask 022
MODE="$1" SHA="$2"
APP=/var/www/quikecommerce NEW="$APP/.yeni" BUN=/root/.bun/bin/bun
exec 9>/run/lock/sportoonline-buyume-release.lock
flock -n 9 || { echo "Başka bir yayın sürüyor" >&2; exit 1; }
cd "$APP"

echo "· paketler kuruluyor"
(cd "$NEW/web" && nice "$BUN" install --frozen-lockfile >"$NEW/web.log" 2>&1) || { tail -n 20 "$NEW/web.log" >&2; exit 1; }
api="$NEW/backend-laravel"
mkdir -p "$api"/storage/framework/{cache/data,sessions,views} "$api/storage/logs" "$api/bootstrap/cache"
rm -f "$api"/bootstrap/cache/{packages,services}.php
ln -s "$APP/backend-laravel/.env" "$api/.env"
(cd "$api" && COMPOSER_ALLOW_SUPERUSER=1 nice composer install --no-dev --no-interaction --no-progress --optimize-autoloader >"$NEW/api.log" 2>&1) || { tail -n 25 "$NEW/api.log" >&2; exit 1; }
for file in .env .env.local; do ln -s "$APP/customer-web-nextjs/$file" "$NEW/web/$file"; done
cp -p admin-panel/deploy/.env "$NEW/panel/.env"
for item in public src next.config.ts tsconfig.json; do ln -s "$APP/customer-web-nextjs/$item" "$NEW/web/$item"; done

pids=()
stop_trial() { for pid in "${pids[@]}"; do kill "$pid" 2>/dev/null || true; done; pids=(); }
trap stop_trial EXIT
answers() { # adres, beklenen metin
  local page
  for _ in $(seq 1 20); do
    if page="$(curl -fsSL -m 15 "$1" 2>/dev/null)" && grep -qF -- "$2" <<<"$page"; then echo "· $1 yanıt veriyor"; return 0; fi
    sleep 1
  done
  echo "Yanıt yok ya da eksik: $1" >&2; return 1
}
echo "· yan portta deneniyor"
routes() { (cd "$1" && php artisan route:list --json | php -r 'echo count(json_decode(stream_get_contents(STDIN)));'); }
old_routes="$(routes backend-laravel)" new_routes="$(routes "$api")"
[[ "$old_routes" == "$new_routes" ]] || { echo "API adres sayısı değişti: $old_routes → $new_routes" >&2; exit 1; }
(cd "$api/public" && exec php -S 127.0.0.1:8199 index.php) >"$NEW/api-deneme.log" 2>&1 & pids+=($!)
(cd "$NEW/web" && NODE_ENV=production exec node node_modules/next/dist/bin/next start -H 127.0.0.1 -p 3103) >"$NEW/web-deneme.log" 2>&1 & pids+=($!)
(cd "$NEW/panel" && NODE_ENV=production PORT=3100 HOSTNAME=127.0.0.1 exec node server.js) >"$NEW/panel-deneme.log" 2>&1 & pids+=($!)
answers http://127.0.0.1:8199/api/v1/site-general-info '"'
answers http://127.0.0.1:8199/api/v1/product-category/list '"'
answers http://127.0.0.1:3103/tr /tr/urun/
answers http://127.0.0.1:3100/ _next/static
stop_trial
if [[ "$MODE" == --yalniz-dene ]]; then echo "Yalnız denendi, canlı değişmedi"; exit 0; fi

# Açık sekmeler önceki sürümün parçalarını ister; yalnız son 35 günün parçaları taşınır.
rsync -a --ignore-existing customer-web-nextjs/.next/static/ "$NEW/web/.next/static/"
rsync -a --ignore-existing admin-panel/deploy/_next/static/ "$NEW/panel/_next/static/"
find "$NEW/web/.next/static" "$NEW/panel/_next/static" -type f -mtime +35 -delete
rm -rf "$NEW/web/.next/cache"
chown -R --reference=customer-web-nextjs/.next "$NEW/web/.next"
chown -R --reference=admin-panel/deploy "$NEW/panel"
for file in packages services; do chown --reference="backend-laravel/bootstrap/cache/$file.php" "$api/bootstrap/cache/$file.php"; chmod --reference="backend-laravel/bootstrap/cache/$file.php" "$api/bootstrap/cache/$file.php"; done

# Değiş tokuş kendi tersidir: geri dönüş aynı çiftleri yeniden değiştirir.
pairs=(
  "$api/vendor backend-laravel/vendor"
  "$api/bootstrap/cache/packages.php backend-laravel/bootstrap/cache/packages.php"
  "$api/bootstrap/cache/services.php backend-laravel/bootstrap/cache/services.php"
  "$api/composer.json backend-laravel/composer.json"
  "$api/composer.lock backend-laravel/composer.lock"
  "$NEW/web/node_modules customer-web-nextjs/node_modules"
  "$NEW/web/.next customer-web-nextjs/.next"
  "$NEW/web/package.json customer-web-nextjs/package.json"
  "$NEW/web/bun.lock customer-web-nextjs/bun.lock"
  "$NEW/panel admin-panel/deploy"
)
swapped=()
swap_all() { local pair; for pair in "${pairs[@]}"; do read -r from to <<<"$pair"; mv --exchange --no-copy -T "$from" "$to"; swapped+=("$pair"); done; }
restart() {
  systemctl reload php8.5-fpm
  pm2 restart customer-web-nextjs quickecommerce-admin >/dev/null
  # Kuyruk işçileri eldeki işi bitirip çıkar, PM2 yeni paketlerle yeniden açar.
  (cd backend-laravel && php artisan queue:restart >/dev/null)
}
healthy() {
  answers https://sportoonline.com/api/v1/site-general-info '"' && answers http://127.0.0.1:3003/tr /tr/urun/ && answers http://127.0.0.1:3000/ _next/static
}
roll_back() {
  local code=$?
  trap - EXIT ERR
  echo "Yayın tamamlanamadı, önceki sürüme dönülüyor" >&2
  for pair in "${swapped[@]}"; do read -r from to <<<"$pair"; mv --exchange --no-copy -T "$from" "$to"; done
  restart
  healthy || echo "Önceki sürüm yanıt vermiyor, hemen bakılmalı" >&2
  exit "$code"
}
echo "· geçiş"
trap roll_back EXIT
swap_all
restart
healthy
trap - EXIT
printf '%s\n' "$SHA" > REVISION
pm2 save >/dev/null
cd /
rm -rf -- "$NEW"
echo "Yayında: $SHA"
