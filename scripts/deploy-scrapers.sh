#!/usr/bin/env bash
export LC_ALL=C
# Deploy changed scraper sources from Git. The host must still hold the approved base.
# deploy-scrapers.sh BASE --check|--apply|--verify
set -euo pipefail
umask 077
base=${1:?base commit}
action=${2:?--check, --apply or --verify}
[[ $base =~ ^[0-9a-f]{40}$ && $action =~ ^--(check|apply|verify)$ ]]
host=${SPORTO_SSH_HOST:-vps-sportoonline}
plan=${LOLA_CALISMA_PLANI:-../calisma-plani}
cd "$(git rev-parse --show-toplevel)"
head=$(git rev-parse HEAD)
test "$(git branch --show-current)" = main
test -z "$(git status --porcelain)"
test "$head" = "$(git ls-remote origin refs/heads/main | cut -f1)"
git merge-base --is-ancestor "$base" "$head"
work=$(mktemp -d "${TMPDIR:-$HOME/tmp}/scrapers.XXXXXX")
trap 'rm -rf -- "$work"' EXIT
mkdir "$work/pack"
files=()
while IFS=$'\t' read -r status f; do
  [[ $f == scrapers/tests/* ]] && continue
  # Only edits of files that the host already runs. New or removed files need a reviewed release.
  [[ $status == M && $f =~ ^scrapers/[a-zA-Z0-9_-]+\.(py|sh)$ && ! -L $f ]] || { echo "Unsupported change: $status $f" >&2; exit 1; }
  files+=("$f")
  git show "$base:$f" | sha256sum | sed "s@  -@  $f@" >> "$work/pack/before"
  git show "$head:$f" | sha256sum | sed "s@  -@  $f@" >> "$work/pack/after"
done < <(git diff --no-renames --name-status "$base" "$head" -- scrapers)
(( ${#files[@]} )) || { echo 'No scraper change.'; exit 0; }
git archive "$head" -- "${files[@]}" > "$work/pack/code.tar"
if [[ $action == --apply ]]; then "$plan/yayin-kapisi" "${LOLA_ARAC:?}" "$host" > /dev/null; fi
tar -C "$work/pack" -cf - . | ssh -o BatchMode=yes -o StrictHostKeyChecking=yes -o ConnectTimeout=8 "$host" "action=$action"$'\n'"$(cat <<'REMOTE'
export LC_ALL=C
set -euo pipefail
root=/var/www/quikecommerce
stage=$(mktemp -d /var/tmp/scrapers.XXXXXX)
trap 'rm -rf -- "$stage"' EXIT
tar -C "$stage" -xf -
cd "$root"
if [[ $action == --verify ]]; then sha256sum --strict -c "$stage/after"; exit; fi
sha256sum --strict -c "$stage/before"
mkdir "$stage/new"; tar -C "$stage/new" -xf "$stage/code.tar"
while read -r _ f; do
  case $f in
    *.sh) bash -n "$stage/new/$f" ;;
    *.py) "$root/venv/bin/python3" -c 'import ast,sys; ast.parse(open(sys.argv[1],encoding="utf-8").read())' "$stage/new/$f" ;;
  esac
done < "$stage/after"
if [[ $action == --check ]]; then echo 'Ready.'; exit; fi
# A new inode per file: a chain that is already running keeps reading its own copy.
while read -r _ f; do
  tmp=$(mktemp "$f.XXXXXX")
  cat "$stage/new/$f" > "$tmp"
  chown --reference="$f" "$tmp"; chmod --reference="$f" "$tmp"; mv -T "$tmp" "$f"
done < "$stage/after"
sha256sum --strict -c "$stage/after"
REMOTE
)"
echo "$action $head"
