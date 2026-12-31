#!/usr/bin/env bash
set -euo pipefail
export LC_ALL=C
cd "$(dirname "$0")/../.."
plan=../calisma-plani
target=$(git rev-parse HEAD)
test "$target" = "$(git rev-parse origin/main)"
test -z "$(git status --porcelain)"
test "$(git branch --show-current)" = main
case "${1:-}" in
  activate)
    "$plan/yayin-kapisi" "${LOLA_ARAC:?}" vps-sportoonline
    ssh -o BatchMode=yes vps-sportoonline 'export LC_ALL=C; set -eu
      cd /var/www/quikecommerce/backend-laravel
      exec 8>/run/lock/sportoonline-buyume-release.lock
      flock -n 8
      WA_ACTIVATE=yes php
      pm2 restart sportoonline-whatsapp >/dev/null
      sleep 3' < ops/whatsapp/health.php
    python3 -B ops/whatsapp/monitor.py
    ;;
  install)
    "$plan/yayin-kapisi" "${LOLA_ARAC:?}" yerel
    test -x "$HOME/.local/share/lola-local/bin/lola-gorev"
    dest="$HOME/.local/share/quickecommerce-whatsapp"
    units="$HOME/.config/systemd/user"
    install -d -m 700 "$dest"
    git archive "$target" ops/whatsapp/{monitor.py,health.php} | tar -x --strip-components=2 -C "$dest"
    echo "$target" > "$dest/REVISION"
    install -m 644 ops/whatsapp/quickecommerce-whatsapp.{service,timer} "$units/"
    systemctl --user daemon-reload
    systemctl --user enable --now quickecommerce-whatsapp.timer
    systemctl --user start quickecommerce-whatsapp.service
    ;;
  *) echo 'install | activate' >&2; exit 2 ;;
esac
