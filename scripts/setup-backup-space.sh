#!/usr/bin/env bash
# =============================================================================
# setup-backup-space.sh
# Setup one-time del bucket di backup su DigitalOcean Spaces
#
# Prerequisiti:
#   - AWS CLI installato (brew install awscli)
#   - Una chiave Spaces ad accesso completo, creata per il setup e revocata
#     subito dopo (BACKUP.md, Step 1-2), in un profilo AWS CLI:
#     aws configure --profile <profilo>
#       AWS Access Key ID:     <full-access-key>
#       AWS Secret Access Key: <full-access-secret>
#       Default region name:   fra1
#       Default output format: json
#
# Uso:
#   AWS_PROFILE=<profilo> ./scripts/setup-backup-space.sh
# =============================================================================

set -euo pipefail

# --- Configurazione ---
BUCKET_NAME="sito-savino-backups"
REGION="fra1"
ENDPOINT="https://${REGION}.digitaloceanspaces.com"
# Il profilo si dichiara a ogni lancio: un nome fisso puntava a una chiave
# ad accesso completo lasciata configurata sulla macchina, e lo script la
# usava senza chiederlo.
AWS_PROFILE="${AWS_PROFILE:?Indica il profilo con la chiave ad accesso completo: AWS_PROFILE=<profilo> $0}"

# Colori per output
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
BLUE='\033[0;34m'
NC='\033[0m' # No Color

info()  { echo -e "${BLUE}[INFO]${NC} $1"; }
ok()    { echo -e "${GREEN}[OK]${NC} $1"; }
warn()  { echo -e "${YELLOW}[WARN]${NC} $1"; }
error() { echo -e "${RED}[ERRORE]${NC} $1"; exit 1; }

# --- Verifica prerequisiti ---
info "Verifico prerequisiti..."

if ! command -v aws &> /dev/null; then
    error "AWS CLI non trovato. Installalo con: brew install awscli"
fi

if ! aws configure list --profile "$AWS_PROFILE" &> /dev/null; then
    error "Profilo AWS '$AWS_PROFILE' non configurato. Esegui: aws configure --profile $AWS_PROFILE"
fi

ok "AWS CLI configurato con profilo '$AWS_PROFILE'"

# Alias per semplificare i comandi
aws_cmd() {
    aws --profile "$AWS_PROFILE" --endpoint-url "$ENDPOINT" "$@"
}

# --- Step 1: Creazione bucket ---
info "Step 1/4 — Creazione bucket '$BUCKET_NAME'..."

if aws_cmd s3api head-bucket --bucket "$BUCKET_NAME" 2>/dev/null; then
    warn "Il bucket '$BUCKET_NAME' esiste già. Proseguo con la configurazione."
else
    aws_cmd s3api create-bucket --bucket "$BUCKET_NAME" --acl private
    ok "Bucket '$BUCKET_NAME' creato con successo."
fi

# --- Step 2: Abilitazione versioning ---
info "Step 2/4 — Abilitazione versioning..."

aws_cmd s3api put-bucket-versioning \
    --bucket "$BUCKET_NAME" \
    --versioning-configuration Status=Enabled

# Verifica
VERSIONING=$(aws_cmd s3api get-bucket-versioning --bucket "$BUCKET_NAME" --query 'Status' --output text)
if [ "$VERSIONING" == "Enabled" ]; then
    ok "Versioning abilitato."
else
    error "Versioning non abilitato correttamente. Stato: $VERSIONING"
fi

# --- Step 3: nessuna Bucket Policy ---
info "Step 3/4 — Nessuna Bucket Policy (chiave limitata al bucket)..."
# Fino al 31/12/2026 qui si applicava una policy Deny su DeleteObject,
# DeleteObjectVersion e DeleteBucket. DigitalOcean però non ammette chiavi
# Spaces *limitate* su un bucket che ha una policy, e la chiave dei workflow
# (backup-writer, accesso completo a tutti i bucket del team) è stata sostituita
# da backup-writer-limitata, che vede solo questo bucket. Fra le due protezioni
# si è scelta la chiave limitata: la copia non cancellabile è su R2 (lock del
# bucket), qui restano versioning e lifecycle. Lo script quindi TOGLIE una
# policy eventualmente presente invece di rimetterla.
if aws_cmd s3api get-bucket-policy --bucket "$BUCKET_NAME" >/dev/null 2>&1; then
    aws_cmd s3api delete-bucket-policy --bucket "$BUCKET_NAME"
    ok "Bucket Policy tolta (le chiavi limitate non funzionano con una policy)."
else
    ok "Nessuna Bucket Policy: corretto."
fi

# --- Step 4: Configurazione Lifecycle Rules ---
info "Step 4/4 — Configurazione Lifecycle Rules..."

# I dump hanno nel nome il loro timestamp e non vengono mai riscritti: non
# diventano mai "noncurrent", quindi la sola NoncurrentVersionExpiration non
# ne cancellava nessuno e i 90 giorni dichiarati erano infiniti. Per `db/`
# serve `Expiration` sull'età dell'oggetto.
#
# `media/` resta com'è, di proposito: è lo specchio del bucket di produzione
# (rclone copy --checksum), e i file non cambiano nome né contenuto. Farli
# scadere per età toglierebbe dal backup foto ancora in produzione, che
# tornerebbero solo al giro della domenica successiva: fino a una settimana
# di buco. Scadono solo le versioni sovrascritte. I manifest settimanali hanno
# nome con la data, come i dump, e seguono i dump.
#
# `db-mensili/` (dal 30/12/2026) tiene la copia del primo backup di ogni mese
# (backup-db.yml): 400 giorni, cioè 12 mensili più quello in corso
# (docs/STANDARD_BACKUP_LOG.md §4, scadenza 13 mesi). Il prefisso non comincia
# con `db/` e la regola dei 90 giorni non lo tocca. Il workflow non pulisce i
# mensili: senza questa regola resterebbero per sempre, ~30 MB l'uno.
LIFECYCLE=$(cat <<EOF
{
    "Rules": [
        {
            "ID": "db-backup-retention-90days",
            "Filter": {
                "Prefix": "db/"
            },
            "Status": "Enabled",
            "Expiration": {
                "Days": 90
            },
            "NoncurrentVersionExpiration": {
                "NoncurrentDays": 90
            }
        },
        {
            "ID": "db-mensili-retention-400days",
            "Filter": {
                "Prefix": "db-mensili/"
            },
            "Status": "Enabled",
            "Expiration": {
                "Days": 400
            },
            "NoncurrentVersionExpiration": {
                "NoncurrentDays": 30
            }
        },
        {
            "ID": "media-manifest-retention-90days",
            "Filter": {
                "Prefix": "media/_manifests/"
            },
            "Status": "Enabled",
            "Expiration": {
                "Days": 90
            }
        },
        {
            "ID": "media-backup-retention-30days",
            "Filter": {
                "Prefix": "media/"
            },
            "Status": "Enabled",
            "NoncurrentVersionExpiration": {
                "NoncurrentDays": 30
            }
        },
        {
            "ID": "cleanup-incomplete-uploads",
            "Filter": {
                "Prefix": ""
            },
            "Status": "Enabled",
            "AbortIncompleteMultipartUpload": {
                "DaysAfterInitiation": 7
            }
        }
    ]
}
EOF
)

echo "$LIFECYCLE" | aws_cmd s3api put-bucket-lifecycle-configuration \
    --bucket "$BUCKET_NAME" \
    --lifecycle-configuration file:///dev/stdin

ok "Lifecycle rules configurate: DB=90gg dalla creazione, DB mensili=400gg, manifest media=90gg, versioni sostituite dei media=30gg, multipart abort=7gg."

# --- Creazione struttura cartelle ---
info "Creazione struttura cartelle nel bucket..."
echo "" | aws_cmd s3 cp - "s3://${BUCKET_NAME}/db/.keep"
echo "" | aws_cmd s3 cp - "s3://${BUCKET_NAME}/media/.keep"
echo "" | aws_cmd s3 cp - "s3://${BUCKET_NAME}/checksums/.keep"
ok "Struttura cartelle creata (db/, media/, checksums/)."

# --- Test: nessun accesso senza firma ---
# Con lo statement Allow su `Principal: "*"` un PUT anonimo veniva accettato.
info "Verifica che il bucket rifiuti le richieste non firmate..."
ANON_STATUS=$(curl -s -o /dev/null -w '%{http_code}' -X PUT --data 'prova' \
    "https://${BUCKET_NAME}.${REGION}.digitaloceanspaces.com/verifica-accesso-anonimo.txt" || true)
if [ "$ANON_STATUS" == "403" ]; then
    ok "PUT non firmato rifiutato (403)."
else
    warn "⚠️  PUT non firmato ha risposto ${ANON_STATUS}: il bucket potrebbe essere scrivibile senza chiavi."
    warn "   Controlla ACL e accessi dal pannello DO."
fi

# --- Riepilogo ---
echo ""
echo "============================================="
echo -e "${GREEN}  SETUP COMPLETATO CON SUCCESSO${NC}"
echo "============================================="
echo ""
echo "  Bucket:     $BUCKET_NAME"
echo "  Regione:    $REGION"
echo "  Endpoint:   $ENDPOINT"
echo "  Versioning: Abilitato"
echo "  Policy:     nessuna (chiave limitata; copia immutabile su R2)"
echo "  Lifecycle:  DB=90gg, DB mensili=400gg, manifest media=90gg, versioni media sostituite=30gg"
echo ""
echo "  ⚠️  PROSSIMI PASSI:"
echo "  1. Crea una API key dedicata per il backup dal pannello DO"
echo "     (Settings → API → Spaces Keys → Generate New Key)"
echo "  2. Configura i GitHub Secrets (vedi BACKUP.md)"
echo "  3. Attiva MFA sull'account DO se non già attivo"
echo ""
