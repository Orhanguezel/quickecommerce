#!/usr/bin/env bash
# Run under the server release lease. Only WhatsApp inbox API and admin UI.
export LC_ALL=C
set -euo pipefail
cd "$(dirname "$0")/.."
server=${DEPLOY_SERVER:?}
[[ $server =~ ^[A-Za-z0-9][A-Za-z0-9_.-]*$ ]]
root=/var/www/quikecommerce
remote() { ssh -o BatchMode=yes -o ConnectTimeout=15 -o ServerAliveInterval=30 "$server" "$@"; }
gate() { ../calisma-plani/yayin-kapisi "${LOLA_ARAC:?}" "$server" >/dev/null; }
gate
git fetch -q origin main
sha=$(git rev-parse HEAD)
base=$(remote "cat $root/REVISION")
[[ $(git branch --show-current) == main && $sha == "$(git rev-parse origin/main)" && -z $(git status --porcelain) ]]
git merge-base --is-ancestor "$base" "$sha"
api=(backend-laravel/app/Services/Whatsapp/WhatsappCatalogReply.php backend-laravel/app/Services/Whatsapp/WhatsappAiReply.php backend-laravel/app/Http/Controllers/Api/V1/Whatsapp/InboxController.php backend-laravel/routes/whatsapp-api.php)
while read -r path; do
  case "$path" in
    admin-panel/src/app/*/admin/system-management/whatsapp/*|backend-laravel/tests/*|backend-laravel/.env.example|ops/whatsapp/*|scripts/deploy-whatsapp.sh|*.md) ;;
    *) [[ " ${api[*]} " == *" $path "* ]] || { echo "Out of scope: $path"; exit 1; } ;;
  esac
done < <(git diff --name-only "$base" "$sha")
[[ $sha != "$base" ]] || exit 0
panel_changed=0
if ! git diff --quiet "$base" "$sha" -- admin-panel; then
  panel_changed=1
fi
work=$(mktemp -d "$HOME/tmp/quickecommerce-wa.XXXXXXXX")
trap 'rm -rf -- "${work:?}"' EXIT
if ((panel_changed)); then
  git clone -q --shared --no-checkout . "$work/source"
  git -C "$work/source" checkout -q --detach "$sha"
  git -C "$work/source" remote set-url origin "$(git remote get-url origin)"
  worker="$PWD/../lola-ajan-ofisi/ops/isci-is.mjs"
  (cd "$work/source/admin-panel" && "$worker" --sunucu "$server" --sunucu-ayari "$root/admin-panel/deploy/.env" --getir admin-panel/deploy -- 'bun run build')
  panel="$work/source/admin-panel/deploy"
  test -s "$panel/server.js"
  grep -rqF 'resume-ai' "$panel/_next/static"
  if grep -rqE 'https?://(127\.0\.0\.1|localhost):8000/api' "$panel/_next/static"; then exit 1; fi
fi
gate
stage="$root/.wa-$sha"
remote "mkdir -m 700 '$stage' && mkdir '$stage/panel'"
trap 'remote "test -e $stage/exchanging || rm -rf -- $stage"; rm -rf -- "${work:?}"' EXIT
git archive "$sha" "${api[@]}" | remote "tar -x --no-same-owner -C $stage"
for f in "${api[@]}"; do
  git show "$base:$f" | sha256sum | sed "s@  -@  $f@"
done | remote "cat >$stage/before"
sha256sum "${api[@]}" | remote "cat >$stage/after"
if ((panel_changed)); then
  rsync -az --exclude=/.env -e 'ssh -o BatchMode=yes' "$panel/" "$server:$stage/panel/"
fi
gate
remote "bash -s -- $base $sha $panel_changed ${api[*]}" <<'REMOTE'
export LC_ALL=C
set -Eeuo pipefail
cd /var/www/quikecommerce
base=$1 sha=$2 panel_changed=$3
shift 3
stage="$PWD/.wa-$sha"
exec 9>/run/lock/sportoonline-buyume-release.lock
flock -n 9
[[ $(cat REVISION) == "$base" ]]
sha256sum --quiet -c "$stage/before"
(cd "$stage"; sha256sum --quiet -c after)
for f in "$@"; do php -l "$stage/$f"; chmod --reference="$f" "$stage/$f"; chown --reference="$f" "$stage/$f"; done
panel=admin-panel/deploy
check_panel() {
  for _ in {1..25}; do
    if curl -fsSL --max-time 8 "http://127.0.0.1:$1/tr/admin/system-management/whatsapp" 2>/dev/null | grep -F '_next/static' >/dev/null; then return 0; fi
    sleep 1
  done
  return 1
}
if ((panel_changed)); then
  cp -p "$panel/.env" "$stage/panel/.env"
  rsync -a --ignore-existing "$panel/_next/static/" "$stage/panel/_next/static/"
  chown -R --reference="$panel" "$stage/panel"
  (cd "$stage/panel"; exec env NODE_ENV=production HOSTNAME=127.0.0.1 PORT=3100 node server.js) >"$stage/trial.log" 2>&1 &
  trial=$!
  trap 'kill "$trial" 2>/dev/null || :' EXIT
  check_panel 3100
  kill -0 "$trial"
  kill "$trial"
  trap - EXIT
fi
swapped=()
swap() { mv --exchange --no-copy -T "$stage/$1" "$2"; swapped+=("$1 $2"); }
restart() {
  systemctl reload php8.5-fpm
  if ((panel_changed)); then pm2 restart quickecommerce-admin >/dev/null; fi
  pm2 restart sportoonline-whatsapp >/dev/null
}
rollback() {
  trap - EXIT
  for ((i=${#swapped[@]}-1;i>=0;i--)); do
    read -r from to <<<"${swapped[i]}"
    mv --exchange --no-copy -T "$stage/$from" "$to"
  done
  restart
  rm "$stage/exchanging"
  echo "Rolled back to $base" >&2
  exit 1
}
touch "$stage/exchanging"
trap rollback EXIT
for f in "$@"; do swap "$f" "$f"; done
if ((panel_changed)); then swap panel "$panel"; fi
sha256sum --quiet -c "$stage/after"
(cd backend-laravel; php artisan route:list --path=resume-ai --json | php -r 'exit(count(json_decode(stream_get_contents(STDIN),true))===1 ? 0 : 1);')
restart
check_panel 3000
(cd backend-laravel; php -r '
require "vendor/autoload.php";
$app = require "bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$catalog = app(App\Services\Whatsapp\WhatsappCatalogReply::class);
if (!$catalog->isFollowup("fiyatı nedir? stokta var mı kaç günde teslim edilir")) exit(1);
')
printf '%s\n' "$sha" > "$stage/REVISION"
mv "$stage/REVISION" REVISION
trap - EXIT
rm "$stage/exchanging"
echo "Published $sha"
REMOTE
