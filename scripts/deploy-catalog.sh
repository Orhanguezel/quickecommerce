#!/usr/bin/env bash
export LC_ALL=C
# Deploy a tested catalog + legal CMS release from Git without changing the admin app.
# Run from the repo root with the approved base, target, and tested Next BUILD_ID.
set -euo pipefail
umask 077
base=${1:?base commit}
target=${2:?approved commit}
build=${3:?tested BUILD_ID}
[[ $base =~ ^[0-9a-f]{40}$ && $target =~ ^[0-9a-f]{40}$ && $build =~ ^[a-zA-Z0-9_-]+$ ]]
host=${SPORTO_SSH_HOST:-vps-sportoonline}
plan=${LOLA_CALISMA_PLANI:-../calisma-plani}
gate() { "$plan/yayin-kapisi" "${LOLA_ARAC:?}" "$host" >/dev/null; }
gate
test "$(git branch --show-current)" = main
test -z "$(git status --porcelain)"
test "$(git rev-parse HEAD)" = "$(git ls-remote origin refs/heads/main | cut -f1)"
git merge-base --is-ancestor "$base" "$target"
git merge-base --is-ancestor "$target" HEAD
git diff --exit-code "$target" HEAD -- backend-laravel customer-web-nextjs
work=$(mktemp -d "${TMPDIR:?}/catalog.XXXXXX")
trap 'rm -rf -- "$work"' EXIT

# Storefront and public settings only. No schema changes or queue operations.
# deploy-catalog.sh BASE TARGET storefront --check|--apply [WEB_SOURCE_BASE]
if [[ $build == storefront ]]; then
  set -E
  trap 'echo "Storefront build or transfer failed at line $LINENO" >&2' ERR
  action=${4:?--check or --apply}
  web_base=${5:-$base}
  [[ $action == --check || $action == --apply ]]
  [[ $web_base =~ ^[0-9a-f]{40}$ ]]
  git merge-base --is-ancestor "$web_base" "$base"
  test "$target" = "$(git rev-parse HEAD)"
  export STOREFRONT_URL=${STOREFRONT_URL:?public HTTPS origin}
  [[ $STOREFRONT_URL =~ ^https://[a-z0-9.-]+$ ]]
  port=${STOREFRONT_PORT:-3003}
  preview=${STOREFRONT_PREVIEW_PORT:-3103}
  [[ $port =~ ^[0-9]{2,5}$ && $preview =~ ^[0-9]{2,5}$ && $port != "$preview" ]]
  opts=(-o BatchMode=yes -o StrictHostKeyChecking=yes -o UpdateHostKeys=no -o ConnectTimeout=8)
  if [[ -f $HOME/.ssh/config ]]; then opts+=(-F "$HOME/.ssh/config"); fi
  remote() { ssh "${opts[@]}" "$host" "$@"; }
  export GIT_LITERAL_PATHSPECS=1
  # The source checkout may predate the deployed Next build. Only accept an
  # exact, known Git base for each file, including files absent in that revision.
  for list in before after added files; do : > "$work/$list"; done
  git diff --no-renames --name-status "$web_base" "$target" -- customer-web-nextjs > "$work/changes"
  git diff --no-renames --name-status "$base" "$target" -- backend-laravel >> "$work/changes"
  while IFS=$'\t' read -r status f; do
    case "$f" in
      customer-web-nextjs/*.test.mjs|backend-laravel/tests/*|backend-laravel/.env.example) continue ;;
      customer-web-nextjs/src/*|customer-web-nextjs/next.config.ts|customer-web-nextjs/public/locales/*.json) ref=$web_base ;;
      backend-laravel/app/Http/Controllers/Api/V1/Com/ComSiteGeneralController.php|backend-laravel/app/Http/Resources/Com/SiteGeneralInfoResource.php|backend-laravel/config/whatsapp.php) ref=$base ;;
      *) echo "Outside storefront scope: $f" >&2; exit 1 ;;
    esac
    test -f "$f" && test ! -L "$f" || exit 1
    if [[ $status == M ]]; then
      git show "$ref:$f" | sha256sum | sed "s@  -@  $f@" >> "$work/before"
    elif [[ $status == A ]]; then
      printf '%s\n' "$f" >> "$work/added"
    else
      echo "Unsupported release operation: $status" >&2; exit 1
    fi
    printf '%s\n' "$f" >> "$work/files"
    sha256sum -- "$f" >> "$work/after"
  done < "$work/changes"
  test -s "$work/files"
  mapfile -t paths < "$work/files"
  git archive "$target" -- "${paths[@]}" > "$work/code.tar"
  # Only public build settings travel to the builder. Private runtime settings
  # stay on the host. Do not source shell code from the remote environment.
  (
    cd customer-web-nextjs
    bun test src/config/routes.test.mjs
    remote 'export LC_ALL=C; cd /var/www/quikecommerce/customer-web-nextjs && node -e '\''const fs=require("fs"),{parseEnv}=require("util");const v={...parseEnv(fs.readFileSync(".env","utf8")),...parseEnv(fs.readFileSync(".env.local","utf8"))};process.stdout.write(JSON.stringify(Object.fromEntries(Object.entries(v).filter(([k])=>k.startsWith("NEXT_PUBLIC_")||k==="NEXT_IMAGE_HOST"))))'\''' |
      node -e '
        const {spawnSync}=require("node:child_process");
        const env=JSON.parse(require("node:fs").readFileSync(0,"utf8"));
        if (env.NEXT_PUBLIC_SITE_URL.replace(/\/$/,"")!==process.env.STOREFRONT_URL ||
            env.NEXT_PUBLIC_REST_API_ENDPOINT!==process.env.STOREFRONT_URL+"/api/v1") throw Error("Unexpected production endpoints");
        const result=spawnSync(process.execPath, ["node_modules/next/dist/bin/next","build"],{
          stdio:"inherit",env:{...process.env,...env,NODE_ENV:"production",NEXT_TELEMETRY_DISABLED:"1"}
        });
        process.exit(result.status ?? 1);
      ' > "$work/build.log" 2>&1 || {
         echo "Production build failed" >&2
         awk '/Unexpected production endpoints|Type error|Module not found|Error:|Failed to compile/{print "Build error at line", NR}' "$work/build.log" | tail -5
         exit 1
       }
    grep -F 'Compiled successfully' "$work/build.log"
    test -s .next/BUILD_ID
    if grep -rqF 'http://127.0.0.1:8000/api/v1' .next/static/chunks; then echo 'Local API in bundle' >&2; exit 1; fi
    tar --exclude=.next/cache --exclude=.next/standalone --exclude='.next/trace*' --exclude=.next/diagnostics \
      --exclude=.next/types --exclude=.next/build -czf "$work/web.tgz" .next
  )
  build_id=$(cat customer-web-nextjs/.next/BUILD_ID)
  [[ $build_id =~ ^[a-zA-Z0-9_-]+$ ]]
  (cd "$work"; sha256sum code.tar web.tgz before after added files > SHA256SUMS)
  gate
  test -z "$(git status --porcelain)"
  test "$target" = "$(git ls-remote origin refs/heads/main | cut -f1)"
  stage=$(remote 'export LC_ALL=C; umask 077; mktemp -d /var/tmp/quick-storefront.XXXXXXXX')
  [[ $stage =~ ^/var/tmp/quick-storefront\.[a-zA-Z0-9]{8}$ ]]
  trap 'remote "export LC_ALL=C; test -e $stage/keep || rm -rf -- $stage"; rm -rf -- "$work"' EXIT
  tar -C "$work" -cf - code.tar web.tgz before after added files SHA256SUMS | remote "export LC_ALL=C; tar -xf - -C $stage"
  gate
  remote "bash -se -- $stage $base $target $build_id $action $STOREFRONT_URL $port $preview" <<'STOREFRONT'
export LC_ALL=C
set -Eeuo pipefail
trap 'echo "Storefront check failed at remote line $LINENO" >&2' ERR
umask 077
stage=$1 base=$2 target=$3 build=$4 action=$5 origin=$6 port=$7 preview=$8
app=/var/www/quikecommerce
web=$app/customer-web-nextjs
candidate=$stage/new/customer-web-nextjs
settings=backend-laravel/.env
flag=WHATSAPP_STOREFRONT_ENABLED=true
exec 8>/run/lock/sportoonline-buyume-release.lock
exec 9>/run/lock/tanitio-sportoonline-favoriler-release.lock
flock -n 8
flock -n 9
cd "$app"
test -f "$settings" && test ! -L "$settings" || exit 1
test ! -e backend-laravel/bootstrap/cache/config.php
test "$(stat -c %d "$web/.next")" = "$(stat -c %d "$stage")"
old_build=$(cat "$web/.next/BUILD_ID")
echo "Active $(cat REVISION) $old_build; candidate $target $build"
(cd "$stage"; sha256sum --quiet -c SHA256SUMS; mkdir new; tar -xf code.tar -C new; tar -xzf web.tgz -C new/customer-web-nextjs)
(cd "$stage/new"; sha256sum --quiet -c ../after)
test "$(cat "$candidate/.next/BUILD_ID")" = "$build"
if [[ $(cat REVISION) == "$target" ]]; then
  sha256sum --quiet -c "$stage/after"
  grep -Fxq "$flag" "$settings"
  echo 'Revision already installed'
  exit 0
fi
test "$(cat REVISION)" = "$base"
test -n "$old_build"
test -f "$web/.env" && test -f "$web/.env.local" || exit 1
test -f "$web/public/apple/apple-touch-icon-180x180.png"
test "$(stat -c %d "$settings")" = "$(stat -c %d "$stage")"
mv --help | grep -q -- '--exchange'
sha256sum --quiet -c "$stage/before"
while read -r f; do test ! -e "$f" && test ! -L "$f" || exit 1; done < "$stage/added"
while read -r f; do
  test -d "$(dirname "$f")"
  if [[ $f == *.php ]]; then php -l "$stage/new/$f"; fi
done < "$stage/files"
test -d "$web/.next/static"
test ! -L "$web/.next"
test -z "$(tail -c 1 "$settings")"
if grep -Eq '^[[:space:]]*(export[[:space:]]+)?WHATSAPP_STOREFRONT_ENABLED[[:space:]]*=' "$settings"; then
  grep -Fxq "$flag" "$settings"
  add_flag=0
else
  add_flag=1
fi
check_channel() {
  (cd backend-laravel; php -r '
    require "vendor/autoload.php";
    $app=require "bootstrap/app.php"; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    $c=App\Models\WhatsappConnection::current();
    if(config("whatsapp.enabled") || !$c?->enabled || !$c->subscribed || !($c->health["connected"]??false) ||
      ($c->health["messaging_status"]??null)!=="AVAILABLE" || !$c->checked_at?->gte(now()->subMinutes(config("whatsapp.health_ttl_minutes")))) exit(1);
    $line=App\Services\Whatsapp\WhatsappPhone::normalize($c->health["display_phone_number"]??"");
    if($argv[1]==="published" && (new App\Http\Resources\Com\SiteGeneralInfoResource([]))->resolve(request())["whatsapp_business_phone"]!==$line) exit(1);
    file_put_contents($argv[2],"https://wa.me/".substr($line,1));
  ' "$1" "$stage/link")
}
check_channel initial
# Keep only the immediately preceding generation of browser chunks.
(cd "$candidate/.next"; find static -type f -print > release-static)
if [[ -f $web/.next/release-static ]]; then
  (cd "$web/.next"; tar -cf - -T release-static) | tar --skip-old-files -C "$candidate/.next" -xf -
else
  (cd "$web/.next"; tar -cf - static) | tar --skip-old-files -C "$candidate/.next" -xf -
fi
chmod -R u+rwX,go+rX "$candidate/.next"
chown -R --reference="$web/.next" "$candidate/.next"
for item in .env .env.local node_modules; do ln -s "$web/$item" "$candidate/$item"; done
if [[ ! -e "$candidate/src/i18n" ]]; then ln -s "$web/src/i18n" "$candidate/src/i18n"; fi
if [[ ! -e "$candidate/next.config.ts" ]]; then ln -s "$web/next.config.ts" "$candidate/next.config.ts"; fi
if [[ ! -e "$candidate/src/config" ]]; then ln -s "$web/src/config" "$candidate/src/config"; fi
ln -s "$web/package.json" "$candidate/package.json"
ln -s "$web/public/apple" "$candidate/public/apple"

canary=
applied=0
flag_added=0
exchanged=0
stop_canary() {
  if [[ -n $canary ]]; then
    if kill -0 "$canary" 2>/dev/null; then kill "$canary"; fi
    if wait "$canary"; then :; else echo 'Canary stopped'; fi
    canary=
  fi
}
finish() {
  rc=$?
  trap - EXIT
  if [[ $rc != 0 && -s $stage/canary.log ]]; then
    awk '/MODULE_NOT_FOUND|EADDRINUSE|ECONNREFUSED|ENOENT|SyntaxError|TypeError/{print "Canary error at log line", NR}' "$stage/canary.log" | tail -5
  fi
  stop_canary
  if [[ $applied == 1 ]]; then
    echo "Restoring revision $base and build $old_build" >&2
    if [[ $exchanged == 1 ]]; then mv --exchange --no-copy -T "$candidate/.next" "$web/.next"; fi
    while read -r f; do
      if [[ -e "$stage/previous/$f" ]]; then
        mv -fT "$stage/previous/$f" "$f"
      elif grep -Fxq "$f" "$stage/added" && [[ -f $f && ! -e $stage/new/$f ]]; then
        mv -T "$f" "$stage/new/$f"
      fi
    done < "$stage/files"
    if [[ $flag_added == 1 ]]; then
      test "$(tail -n1 "$settings")" = "$flag"
      truncate -s "-$((${#flag} + 1))" "$settings"
    fi
    systemctl reload php8.5-fpm
    if [[ $exchanged == 1 ]]; then pm2 reload customer-web-nextjs >/dev/null; fi
    sha256sum --quiet -c "$stage/before"
    test "$(cat "$web/.next/BUILD_ID")" = "$old_build"
    echo 'Rollback verified'
  fi
  rm -f "$stage/keep"
  exit "$rc"
}
trap finish EXIT
(cd "$candidate"; exec node node_modules/next/dist/bin/next start -H 127.0.0.1 -p "$preview") > "$stage/canary.log" 2>&1 &
canary=$!
check_routes() {
  local url=http://127.0.0.1:$1 status
  curl -fsS --retry 8 --retry-connrefused --retry-delay 1 -m 15 "$url/tr/hesabim?tab=addresses" -o "$stage/account"
  grep -q 'Hesabım' "$stage/account"
  status=$(curl -sS -m 10 -o /dev/null -w '%{http_code} %{redirect_url}' "$url/tr/adreslerim")
  test "$status" = "308 $url/tr/hesabim?tab=addresses"
  curl -fsS -m 10 "$url/tr/apple/apple-touch-icon-180x180.png" -o "$stage/icon"
  cmp "$stage/icon" "$web/public/apple/apple-touch-icon-180x180.png"
  curl -fsS -m 10 "$url/tr" -o "$stage/home"
  grep -q '/tr/urun/' "$stage/home"
  echo "Route checks passed on $1"
}
check_routes "$preview"
kill -0 "$canary"
if [[ $action == --check ]]; then
  echo "Canary verified, live unchanged $base"
  exit 0
fi
# The previous files stay on the same filesystem until acceptance. No permanent
# source backups, environment copies, migration or worker restart.
touch "$stage/keep"
applied=1
while read -r f; do
  chmod 0644 "$stage/new/$f"
  if [[ -f $f ]]; then
    chown --reference="$f" "$stage/new/$f"
    mkdir -p "$stage/previous/$(dirname "$f")"
    ln "$f" "$stage/previous/$f"
  else
    chown --reference="$(dirname "$f")" "$stage/new/$f"
  fi
  mv -fT "$stage/new/$f" "$f"
done < "$stage/files"
sha256sum --quiet -c "$stage/after"
if [[ $add_flag == 1 ]]; then
  printf '%s\n' "$flag" >> "$settings"
  flag_added=1
fi
systemctl reload php8.5-fpm
check_channel published
curl -fsS --retry 3 -m 15 "$origin/api/v1/site-general-info?_release=$build" |
  php -r '$s=json_decode(stream_get_contents(STDIN),true)["site_settings"]??[]; if(!isset($s["whatsapp_business_phone"])||array_key_exists("com_google_recaptcha_v3_secret_key",$s)||"https://wa.me/".substr($s["whatsapp_business_phone"],1)!==file_get_contents($argv[1])) exit(1);' "$stage/link"
echo 'Verified public business link with outbound channel off'
# Warm the homepage after the settings change, including the ISR refresh.
for attempt in {1..40}; do
  curl -fsS -m 15 "http://127.0.0.1:$preview/tr" -o "$stage/home"
  if grep -Fqf "$stage/link" "$stage/home"; then break; fi
  sleep 4
done
grep -Fqf "$stage/link" "$stage/home"
stop_canary
mv --exchange --no-copy -T "$candidate/.next" "$web/.next"
exchanged=1
pm2 reload customer-web-nextjs >/dev/null
check_routes "$port"
grep -Fqf "$stage/link" "$stage/home"
test "$(cat "$web/.next/BUILD_ID")" = "$build"
curl -fsS -m 20 "$origin/tr?_release=$build" -o "$stage/published"
grep -Fqf "$stage/link" "$stage/published"
test "$(curl -sS -m 15 -o /dev/null -w '%{http_code} %{redirect_url}' "$origin/tr/adreslerim")" = "308 $origin/tr/hesabim?tab=addresses"
sha256sum --quiet -c "$stage/after"
printf '%s\n' "$target" > "$stage/REVISION"
chmod 0644 "$stage/REVISION"
mv -fT "$stage/REVISION" REVISION
applied=0
echo "Verified $(cat REVISION) $build; rollback Git $base; static generations <= 2"
STOREFRONT
  exit 0
fi


# API-only catalog changes do not require a store rebuild or a migration.
if [[ $build == api-only ]]; then
  file=backend-laravel/app/Http/Resources/ProductChildCategoryResource.php
  test "$(git diff --name-only "$base" "$target" -- backend-laravel/app)" = "$file"
  git diff --exit-code "$base" "$target" -- customer-web-nextjs backend-laravel ':(exclude)backend-laravel/tests/**' ":(exclude)$file"
  git show "$base:$file" > "$work/previous"
  git show "$target:$file" > "$work/candidate"
  old=$(sha256sum "$work/previous" | cut -d' ' -f1)
  new=$(sha256sum "$work/candidate" | cut -d' ' -f1)
  cmp "$file" "$work/candidate"
  [[ $old != "$new" ]]
  if [[ ${4:-} == --check ]]; then
    echo "API package verified for $target"
    exit 0
  fi
  test "${4:-}" = --apply
  opts=(-o BatchMode=yes -o StrictHostKeyChecking=yes -o UpdateHostKeys=no -o ConnectTimeout=8)
  gate
  stage=$(ssh "${opts[@]}" "$host" 'umask 077; mktemp -d /var/tmp/quick-resource.XXXXXX')
  [[ $stage =~ ^/var/tmp/quick-resource\.[a-zA-Z0-9]{6}$ ]]
  tar -C "$work" -cf - previous candidate | ssh "${opts[@]}" "$host" "tar -xf - -C $stage"
  gate
  ssh "${opts[@]}" "$host" "bash -se -- $stage $base $target $old $new $file" <<'API'
export LC_ALL=C
set -euo pipefail
umask 077
stage=$1 base=$2 target=$3 old=$4 new=$5 file=$6
trap 'rm -rf -- "$stage"' EXIT
cd /var/www/quikecommerce
exec 8>/run/lock/sportoonline-buyume-release.lock
exec 9>/run/lock/tanitio-sportoonline-favoriler-release.lock
flock -n 8
flock -n 9
if [[ $(cat REVISION) == "$target" ]]; then
  echo "$new  $file" | sha256sum -c -
  exit 0
fi
test "$(cat REVISION)" = "$base"
echo "$old  $file" | sha256sum -c -
test "$(stat -c %d "$stage")" = "$(stat -c %d "$file")"
echo "$old  $stage/previous" | sha256sum -c -
echo "$new  $stage/candidate" | sha256sum -c -
php -l "$stage/candidate"
chmod --reference="$file" "$stage/previous" "$stage/candidate"
chown --reference="$file" "$stage/previous" "$stage/candidate"
url="https://sportoonline.com/api/v1/product-category/list?language=tr&per_page=1000"
fetch() {
  curl -fsS --max-time 15 --resolve sportoonline.com:443:127.0.0.1 "$url&_release=$target-$1" -o "$stage/$1.json"
  php -r '$v=json_decode(file_get_contents($argv[1]),true); if (empty($v["data"]))exit(1);' "$stage/$1.json"
}
fetch before
rollback() {
  trap - ERR
  mv "$stage/previous" "$file"
  systemctl reload php8.5-fpm
  echo 'Resource reverted' >&2
  exit 1
}
trap rollback ERR
mv "$stage/candidate" "$file"
systemctl reload php8.5-fpm
sleep 1
fetch after
cmp "$stage/before.json" "$stage/after.json"
echo "$new  $file" | sha256sum -c -
printf '%s\n' "$target" > "$stage/REVISION"
chmod 644 "$stage/REVISION"
mv "$stage/REVISION" REVISION
trap - ERR
echo "API verified $(cat REVISION)"
API
  exit 0
fi
test "$(cat customer-web-nextjs/.next/BUILD_ID)" = "$build"
migration=database/migrations/2026_12_19_180000_ensure_legal_cms_pages_exist.php
git diff --name-only --diff-filter=M "$base" "$target" -- backend-laravel/app customer-web-nextjs/src > "$work/files"
grep -Eq '^backend-laravel/app/' "$work/files"
git diff --name-only "$base" "$target" -- backend-laravel customer-web-nextjs | grep -v '^backend-laravel/tests/' > "$work/changes"
diff -u <(sort "$work/changes") <(printf '%s\n' "backend-laravel/$migration" | cat - "$work/files" | sort)
mapfile -t paths < "$work/files"
export GIT_LITERAL_PATHSPECS=1
git archive "$target" -- "${paths[@]}" "backend-laravel/$migration" > "$work/code.tar"
git archive "$base" -- "${paths[@]}" > "$work/revert.tar"
for f in "${paths[@]}"; do
  git show "$base:$f" | sha256sum | sed "s@  -@  $f@"
done > "$work/before"
sha256sum -- "${paths[@]}" "backend-laravel/$migration" > "$work/after"
tar --exclude=.next/cache --exclude=.next/standalone --exclude=.next/trace --exclude=.next/trace-build \
  --exclude=.next/diagnostics --exclude=.next/types --exclude=.next/build \
  -C customer-web-nextjs -czf "$work/web.tgz" .next
(cd "$work"; sha256sum code.tar revert.tar web.tgz files before after > SHA256SUMS)
if [[ ${4:-} == --check ]]; then
  (cd "$work"
    sha256sum -c SHA256SUMS
    mkdir new old
    tar -xf code.tar -C new
    tar -xf revert.tar -C old
    tar -xzf web.tgz -C new
    (cd new; sha256sum --quiet -c ../after; test "$(cat .next/BUILD_ID)" = "$build")
    (cd old; sha256sum --quiet -c ../before)
    echo "package verified for $target"
  )
  exit 0
fi
test "${4:-}" = --apply
opts=(-o BatchMode=yes -o StrictHostKeyChecking=yes -o UpdateHostKeys=no -o ConnectTimeout=8)
stage=$(ssh "${opts[@]}" "$host" 'umask 077; mktemp -d /var/tmp/quick-catalog.XXXXXX')
[[ $stage =~ ^/var/tmp/quick-catalog\.[a-zA-Z0-9]{6}$ ]]
echo "stage=$stage"
tar -C "$work" -cf - code.tar revert.tar web.tgz files before after SHA256SUMS | ssh "${opts[@]}" "$host" "tar -xf - -C $stage"
gate
ssh "${opts[@]}" "$host" "bash -se -- $stage $base $target $build $migration" <<'REMOTE'
export LC_ALL=C
set -euo pipefail
umask 077
stage=$1 base=$2 target=$3 build=$4 migration=$5
app=/var/www/quikecommerce
web=$app/customer-web-nextjs
backup=/var/backups/quikecommerce/sportoonline-cms-${target:0:9}.sql.gz
exec 8>/run/lock/sportoonline-buyume-release.lock
exec 9>/run/lock/tanitio-sportoonline-favoriler-release.lock
flock -n 8
flock -n 9
cd "$app"
if [[ $(cat REVISION) == "$target" ]]; then
  sha256sum --quiet -c "$stage/after"
  test "$(cat "$web/.next/BUILD_ID")" = "$build"
  echo 'already deployed'
  exit 0
fi
test "$(cat REVISION)" = "$base"
test ! -e "backend-laravel/$migration"
test -f "$web/.next/BUILD_ID"
test ! -e "$stage/old-web"
test "$(stat -c %d "$web/.next")" = "$(stat -c %d "$stage")"
sha256sum -c "$backup.sha256"
gzip -t "$backup"
(cd "$stage"; sha256sum -c SHA256SUMS; mkdir new old; tar -xf code.tar -C new; tar -xf revert.tar -C old; tar -xzf web.tgz -C new)
sha256sum --quiet -c "$stage/before"
(cd "$stage/old"; sha256sum --quiet -c "$stage/before")
(cd "$stage/new"; sha256sum --quiet -c "$stage/after")
test "$(cat "$stage/new/.next/BUILD_ID")" = "$build"
find "$stage/new/backend-laravel" -type f -name '*.php' -exec php -l {} \; >"$stage/lint"
test "$(grep -c 'No syntax errors detected' "$stage/lint")" = "$(find "$stage/new/backend-laravel" -type f -name '*.php'|wc -l)"
chmod -R u+rwX,go+rX "$stage/new/.next"
chown -R --reference="$web/.next" "$stage/new/.next"
sql() { mysql -NBe "$1" sportoonline; }
scope="slug IN ('satici-sozlesmesi','mesafeli-satis-sozlesmesi','on-bilgilendirme-formu','cerez-politikasi')"
test "$(sql "SELECT COUNT(*) FROM pages WHERE $scope")" = 0
test "$(sql "SELECT COUNT(*) FROM migrations WHERE migration='$(basename "$migration" .php)'")" = 0
old_pages=$(sql 'SELECT COUNT(*) FROM pages')
old_migrations=$(sql 'SELECT COUNT(*) FROM migrations')
test "$old_pages" = "$(gzip -cd "$backup" | grep -c '^INSERT INTO `pages`')"
test "$old_migrations" = "$(gzip -cd "$backup" | grep -c '^INSERT INTO `migrations`')"
swap_sources() {
  while IFS= read -r f; do
    install -m 0644 "$stage/$1/$f" "$stage/change"
    chown --reference="$f" "$stage/change"
    mv -f "$stage/change" "$f"
  done <"$stage/files"
}
rollback() {
  trap - ERR
  echo 'Application rollback; preserve CMS data and migration ledger' >&2
  swap_sources old
  if test -d "$stage/old-web"; then
    if test -d "$web/.next"; then mv "$web/.next" "$stage/rejected"; fi
    mv "$stage/old-web" "$web/.next"
    pm2 reload customer-web-nextjs >/dev/null
  fi
  systemctl reload php8.5-fpm
  sha256sum --quiet -c "$stage/before"
  exit 1
}
trap rollback ERR
install -m 0644 "$stage/new/backend-laravel/$migration" "backend-laravel/$migration"
(cd backend-laravel; php artisan migrate --force --no-interaction --path="$migration")
test "$(sql "SELECT COUNT(DISTINCT slug) FROM pages WHERE $scope AND status='publish' AND LENGTH(content)>0")" = 4
test "$(sql 'SELECT COUNT(*) FROM pages')" = "$((old_pages+4))"
test "$(sql 'SELECT COUNT(*) FROM migrations')" = "$((old_migrations+1))"
swap_sources new
sha256sum --quiet -c "$stage/after"
systemctl reload php8.5-fpm
mv "$web/.next" "$stage/old-web"
mv "$stage/new/.next" "$web/.next"
pm2 reload customer-web-nextjs >/dev/null
sleep 2
curl -fsS --retry 5 --retry-connrefused --retry-delay 2 -m 15 -H 'Host: sportoonline.com' http://127.0.0.1:3003/tr/cerez-politikasi -o "$stage/page"
grep -q 'Çerez Politikası' "$stage/page"
for slug in cerez-politikasi mesafeli-satis-sozlesmesi on-bilgilendirme-formu satici-sozlesmesi; do
  curl -fsS -m 15 "https://sportoonline.com/api/v1/pages/$slug?language=tr" | php -r '$r=json_decode(stream_get_contents(STDIN),true); if(empty($r["content"]))exit(1);'
done
curl -fsS -m 20 "https://sportoonline.com/api/v1/product-category/list?language=tr&per_page=100&_release=$build" | php -r '$r=json_decode(stream_get_contents(STDIN),true);if(empty($r["data"]))exit(1);'
printf '%s\n' "$target" > "$stage/REVISION"
chmod 644 "$stage/REVISION"
mv "$stage/REVISION" REVISION
trap - ERR
echo "verified $(cat REVISION) $(cat "$web/.next/BUILD_ID")"
REMOTE
