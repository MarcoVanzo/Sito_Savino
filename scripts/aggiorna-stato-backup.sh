#!/usr/bin/env bash
# =============================================================================
# aggiorna-stato-backup.sh
#
# Dice a /api/stato-backup (StatoDeiBackupController) cosa ha appena fatto un
# workflow di backup o di verifica del restore. Lo usano backup-db.yml,
# backup-media.yml e verifica-restore.yml.
#
# Uso:   scripts/aggiorna-stato-backup.sh '<corpo JSON>'
# Env:   STATO_BACKUP_TOKEN  secret del repository (vuoto: non fa niente)
#        URL_SITO            indirizzo del sito, senza barra finale
#
# Non fa mai fallire il workflow: il backup è riuscito o no indipendentemente
# dallo stato pubblico. Se l'aggiornamento non arriva, lo stato invecchia e
# dopo 26 ore diventa rosso da solo, che è il segnale giusto.
#
# Il repository è pubblico: nel log solo il codice HTTP, mai il corpo della
# risposta né il token. Il token passa a curl da un descrittore, non come
# argomento (che si vedrebbe nell'elenco dei processi).
# =============================================================================

set -euo pipefail

CORPO="${1:?corpo JSON mancante}"

if [ -z "${STATO_BACKUP_TOKEN:-}" ]; then
  echo "ℹ️ STATO_BACKUP_TOKEN non impostato: stato pubblico dei backup non aggiornato."
  exit 0
fi

URL="${URL_SITO:?URL_SITO mancante}/api/stato-backup"

CODICE=$(curl -sS -o /dev/null -w '%{http_code}' \
  --connect-timeout 10 --max-time 20 \
  --retry 2 --retry-delay 5 --retry-all-errors \
  -X POST \
  -H @<(printf 'Authorization: Bearer %s\n' "$STATO_BACKUP_TOKEN") \
  -H 'Content-Type: application/json' \
  -H 'Accept: application/json' \
  --data "$CORPO" \
  "$URL" 2>/dev/null) || true

if [ "${CODICE:-000}" = "204" ]; then
  echo "📡 Stato pubblico dei backup aggiornato."
else
  echo "::warning::Stato pubblico dei backup non aggiornato (HTTP ${CODICE:-000})."
fi
