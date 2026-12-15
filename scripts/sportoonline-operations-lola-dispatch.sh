#!/usr/bin/env bash
set -euo pipefail

workspace=${1:?Sportoonline workspace path required}
session=${2:?Lola coordinator session ID required}
orca=${ORCA_CLI_COMMAND:-"$HOME/.local/bin/orca-ide"}
relay_title='Sportoonline bildirim aktarıcısı'
relay_file=${STATE_DIRECTORY:?"Lola aktarım durumu dizini gerekli"}/relay

if ssh -o BatchMode=yes -o ConnectTimeout=8 vps-sportoonline \
    '/usr/bin/python3 /opt/sportoonline-operations/notifications.py has-pending'; then
  :
else
  status=$?
  if [ "$status" -eq 3 ]; then
    exit 0
  fi
  exit "$status"
fi

state=$("$orca" agent list --worktree "path:$workspace" --json |
  jq -er --arg session "$session" '.result.agents[] | select(.orcaSessionId == $session) | .state')
case "$state" in
  working|waiting) exit 0 ;;
  idle|done) ;;
  *) printf 'Beklenmeyen Lola oturum durumu: %s\n' "$state" >&2; exit 1 ;;
esac

saved_relay=$(cat "$relay_file" 2>/dev/null || true)
relay=$("$orca" terminal list --worktree "path:$workspace" --json |
  jq -er --arg handle "$saved_relay" '
    if .ok then [.result.terminals[] | select(.handle == $handle and .connected) | .handle] | first // ""
    else error(.error.message) end')
if [ -z "$relay" ]; then
  relay=$("$orca" terminal create --worktree "path:$workspace" --title "$relay_title" --keep-open --json |
    jq -er '.result.terminal.handle // .result.handle // error("Lola aktarım terminali oluşturulamadı")')
  printf '%s\n' "$relay" > "$relay_file"
fi

"$orca" orchestration send --from "$relay" --to "orca_session_id:$session" --type status \
  --subject 'Sportoonline operasyon kuyruğunda bekleyen bildirim var' \
  --body 'Bu otomatik bildirimdir. Kuyruğu önceki koordinatör talimatına göre okuyup sonuçlandır.' \
  --json | jq -e '.ok == true'
