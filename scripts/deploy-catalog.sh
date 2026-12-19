#!/usr/bin/env bash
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
gate() { "$plan/yayin-kapisi" "${LOLA_ARAC:?}" >/dev/null; }
gate
test "$(git branch --show-current)" = main
test -z "$(git status --porcelain)"
test "$(git rev-parse HEAD)" = "$(git ls-remote origin refs/heads/main | cut -f1)"
git merge-base --is-ancestor "$base" "$target"
git merge-base --is-ancestor "$target" HEAD
git diff --exit-code "$target" HEAD -- backend-laravel customer-web-nextjs
work=$(mktemp -d "${TMPDIR:?}/catalog.XXXXXX")
trap 'rm -rf -- "$work"' EXIT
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
