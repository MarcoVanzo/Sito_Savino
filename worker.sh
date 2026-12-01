#!/bin/bash
# Worker della coda (componente `worker` di .do/app.yaml).
#
# `queue:work` esce di proposito per rinnovarsi (--max-time, --max-jobs,
# --memory, `queue:restart`). Lanciato direttamente, ogni uscita era un
# riavvio del container: uno l'ora, abbastanza da far scattare l'allarme
# RESTART_COUNT di App Platform senza nessun guasto. Qui il processo riparte
# dentro il container, e l'allarme resta per i crash veri.
#
# Uscite previste (ripartono): 0 (limiti di tempo/job, queue:restart) e 12
# (--memory). Qualunque altro codice esce dal container, che App Platform
# riavvia e conta: è un guasto da vedere.

set -u

WORKER_PID=""

# Al rilascio App Platform manda SIGTERM al processo principale, cioè a questo
# script: va girato a queue:work, che finisce il job in corso ed esce.
termina() {
    if [ -n "$WORKER_PID" ]; then
        kill -TERM "$WORKER_PID" 2>/dev/null
        wait "$WORKER_PID"
    fi
    exit 0
}
trap termina TERM INT

while true; do
    php artisan queue:work "$@" &
    WORKER_PID=$!
    wait "$WORKER_PID"
    ESITO=$?
    WORKER_PID=""

    if [ "$ESITO" -ne 0 ] && [ "$ESITO" -ne 12 ]; then
        echo "queue:work uscito con codice $ESITO: esco anch'io" >&2
        exit "$ESITO"
    fi
done
