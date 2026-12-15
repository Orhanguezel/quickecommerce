#!/usr/bin/env bash
# Sportoonline operasyon bildirimlerini (siparis/odeme/kargo/iade olaylari ->
# Telegram kanali + Lola kuyrugu) bu repodaki kaynaktan kurar.
#
#   sudo scripts/sportoonline-operations-install.sh            # kur / guncelle (idempotent)
#   scripts/sportoonline-operations-install.sh --dogrula       # kurulu == kaynak mi? (salt okunur)
#
# Kurulum yalniz git'teki dosyalari kopyalar ve kurulu surumu REVISION'a yazar.
# Telegram bot/kanal bilgisi (sir) repoda degildir: sunucuda
# /etc/sportoonline-operations/telegram-route (root, 600) olarak durur ve
# systemd LoadCredential ile servise verilir. Dosya yoksa servis olaylari
# toplamaya devam eder, Telegram teslimi "baglanti bekliyor" durumunda kalir.
#
# HEDEF_KOK yalniz test icindir (varsayilan: /).
set -euo pipefail

kaynak=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
kok=${HEDEF_KOK:-}
uygulama_dizini="$kok/opt/sportoonline-operations"
birim_dizini="$kok/etc/systemd/system"
kimlik_dosyasi="$kok/etc/sportoonline-operations/telegram-route"

# kaynak-dosya:hedef-yol:mod
dosyalar=(
  "sportoonline-operations-notifications.py:$uygulama_dizini/notifications.py:755"
  "sportoonline-operations.service:$birim_dizini/sportoonline-operations.service:644"
  "sportoonline-operations.timer:$birim_dizini/sportoonline-operations.timer:644"
)

revizyon() {
  git -C "$kaynak" rev-parse HEAD
}

dogrula() {
  local sapma=0 giris kaynak_dosya hedef
  for giris in "${dosyalar[@]}"; do
    IFS=: read -r kaynak_dosya hedef _ <<<"$giris"
    if [[ ! -f "$hedef" ]]; then
      printf 'EKSIK  %s\n' "$hedef"
      sapma=1
    elif ! cmp -s "$kaynak/$kaynak_dosya" "$hedef"; then
      printf 'SAPMA  %s (kaynak: scripts/%s)\n' "$hedef" "$kaynak_dosya"
      sapma=1
    else
      printf 'AYNI   %s\n' "$hedef"
    fi
  done
  if [[ -f "$uygulama_dizini/REVISION" ]]; then
    printf 'Kurulu revizyon: %s\n' "$(cat "$uygulama_dizini/REVISION")"
  else
    printf 'Kurulu revizyon: kayitli degil\n'
  fi
  [[ -f "$kimlik_dosyasi" ]] || printf 'UYARI  %s yok: Telegram teslimi kapali\n' "$kimlik_dosyasi"
  return "$sapma"
}

kur() {
  local giris kaynak_dosya hedef mod rev
  if [[ -n $(git -C "$kaynak" status --porcelain -- .) ]]; then
    printf 'scripts/ altinda commitlenmemis degisiklik var; kurulum yalniz commitli kaynaktan yapilir\n' >&2
    exit 1
  fi
  rev=$(revizyon)
  for giris in "${dosyalar[@]}"; do
    IFS=: read -r kaynak_dosya hedef mod <<<"$giris"
    install -D -m "$mod" "$kaynak/$kaynak_dosya" "$hedef"
  done
  printf '%s\n' "$rev" >"$uygulama_dizini/REVISION"
  if [[ -z $kok ]]; then
    systemctl daemon-reload
    systemctl enable --now sportoonline-operations.timer
  fi
  dogrula
}

case "${1:-}" in
  --dogrula) dogrula ;;
  "") kur ;;
  *) printf 'Kullanim: %s [--dogrula]\n' "$0" >&2; exit 2 ;;
esac
