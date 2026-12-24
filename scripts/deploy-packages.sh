#!/usr/bin/env bash
# Mağaza, yönetim paneli ve API'nin paketlerini GitHub main'inden birlikte yeniler. Derleme işçi bilgisayarda yapılır.
#   DEPLOY_SERVER=<ssh adı> scripts/deploy-packages.sh                 derler, sunucuda yan portta dener, geçer; sorun olursa kendisi geri döner
#   DEPLOY_SERVER=<ssh adı> scripts/deploy-packages.sh --yalniz-dene   derler ve yan portta dener, canlı değişmez
# Mağaza ya da API kodu canlıdan farklıysa durur: kod deploy-catalog.sh ile yayınlanır. Panel bu betikle bütün olarak çıkar.
# Şema ve veri değişmez.
export LC_ALL=C
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
SERVER="${DEPLOY_SERVER:?DEPLOY_SERVER gerekli (ssh adı)}"
APP=/var/www/quikecommerce
MODE="${1:-yayin}"
case "$MODE" in yayin|--yalniz-dene) ;; *) echo "Bilinmeyen seçenek: $MODE" >&2; exit 2 ;; esac
[[ "$SERVER" =~ ^[A-Za-z0-9][A-Za-z0-9_.-]*$ ]] || { echo "Geçersiz sunucu adı" >&2; exit 2; }
gate() { "$ROOT/../calisma-plani/yayin-kapisi" "${LOLA_ARAC:?LOLA_ARAC gerekli}" "$SERVER" >/dev/null; }
remote() { ssh -o BatchMode=yes -o ConnectTimeout=15 -o ServerAliveInterval=30 "$SERVER" "$@"; }

gate
cd "$ROOT"
git fetch -q origin main
SHA="$(git rev-parse HEAD)"
[[ "$SHA" == "$(git rev-parse origin/main)" && -z "$(git status --porcelain --untracked-files=no)" ]] ||
  { echo "Yalnız temiz ve GitHub ile aynı main yayınlanır" >&2; exit 1; }
LIVE="$(remote "cat $APP/REVISION")"
git merge-base --is-ancestor "$LIVE" "$SHA" || { echo "Canlı sürüm main'de değil: $LIVE" >&2; exit 1; }
git diff --quiet "$LIVE" "$SHA" -- customer-web-nextjs backend-laravel ':!*/package.json' ':!*/bun.lock' ':!*/package-lock.json' \
  ':!backend-laravel/composer.json' ':!backend-laravel/composer.lock' ':!backend-laravel/vendor' ':!backend-laravel/tests' ':!backend-laravel/bootstrap/cache' ||
  { echo "Mağaza ya da API kodu canlıdan farklı; önce deploy-catalog.sh" >&2; exit 1; }

work="$(mktemp -d "$HOME/tmp/quickecommerce-yayin.XXXXXX")"
trap 'rm -rf -- "${work:?}"' EXIT
git clone -q --shared --no-checkout "$ROOT" "$work/kaynak"
git -C "$work/kaynak" checkout -q --detach "$SHA"
git -C "$work/kaynak" remote set-url origin "$(git remote get-url origin)"

echo "==> Derleme"
YALNIZ_DERLE=1 DERLEME_KOPYASI="$work/cikti" lola-site-derle "$SERVER" "$APP" "$SHA" customer-web-nextjs/.next .next-yeni -- 'bun run build' &
jobs=($!)
(cd "$work/kaynak/admin-panel" && "$ROOT/../lola-ajan-ofisi/ops/isci-is.mjs" --sunucu "$SERVER" --sunucu-ayari "$APP/admin-panel/deploy/.env" \
  --getir admin-panel/deploy -- 'bun run build') &
jobs+=($!)
failed=0
for job in "${jobs[@]}"; do wait "$job" || failed=1; done
panel="$work/kaynak/admin-panel/deploy" web="$work/cikti/customer-web-nextjs/.next"
[[ "$failed" == 0 && -s "$panel/server.js" && -d "$panel/_next/static" && -s "$web/BUILD_ID" ]] || { echo "Derleme başarısız, canlı değişmedi" >&2; exit 1; }
if grep -rqE 'https?://(127\.0\.0\.1|localhost):8000/api' "$web/static/chunks" "$panel/_next/static"; then echo "Pakete yerel API adresi girmiş" >&2; exit 1; fi

echo "==> Aktarım ve deneme"
gate
remote "rm -rf -- $APP/.yeni && mkdir -p $APP/.yeni/web $APP/.yeni/panel"
git archive "$SHA" backend-laravel ':!backend-laravel/vendor' ':!backend-laravel/tests' | remote "tar -x --no-same-owner -C $APP/.yeni"
git archive "$SHA":customer-web-nextjs package.json bun.lock | remote "tar -x --no-same-owner -C $APP/.yeni/web"
rsync -az -e 'ssh -o BatchMode=yes' "$web" "$SERVER:$APP/.yeni/web/"
rsync -az --exclude=/.env -e 'ssh -o BatchMode=yes' "$panel/" "$SERVER:$APP/.yeni/panel/"
gate
# Dosyadan koşar: standart girdiden okunsaydı içindeki bir komut betiğin kalanını yutabilirdi.
remote "cat > $APP/.yeni/yayin.sh" < "$ROOT/scripts/vps-packages.sh"
remote "bash $APP/.yeni/yayin.sh $MODE $SHA </dev/null"
