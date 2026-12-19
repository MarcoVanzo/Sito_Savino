# 🔒 Sistema di Backup — Sito Savino

Sistema di backup sicuro e protetto da cancellazione, interamente su DigitalOcean.

## Indice

- [Architettura](#architettura)
- [Setup Iniziale](#setup-iniziale)
- [Come Funziona](#come-funziona)
- [Backup Database (Giornaliero)](#backup-database-giornaliero)
- [Backup Media (Settimanale)](#backup-media-settimanale)
- [Restore](#restore)
- [Verifica Integrità](#verifica-integrità)
- [Costi](#costi)
- [Troubleshooting](#troubleshooting)

---

## Architettura

```
┌─────────────────────────────────────────────────────────────┐
│                    DigitalOcean                              │
│                                                             │
│  ┌─────────────┐     ┌────────────────────────────────────┐ │
│  │  Produzione  │     │   Bucket di Backup                 │ │
│  │             │     │   sito-savino-backups               │ │
│  │  MySQL DB   │────▶│                                    │ │
│  │  (managed)  │ GPG │   🔒 Versioning ON                 │ │
│  │             │     │   🛡️ Bucket Policy: No Delete       │ │
│  │  DO Spaces  │────▶│   ♻️ Lifecycle: 90gg DB, 30gg Media │ │
│  │  (media)    │copy │                                    │ │
│  └─────────────┘     │   📁 db/YYYY/MM/backup-*.gpg       │ │
│                      │   📁 media/...                      │ │
│                      └────────────────────────────────────┘ │
│                                                             │
│  Orchestrazione: GitHub Actions (schedulato)                │
└─────────────────────────────────────────────────────────────┘
```

### Cosa protegge cosa

| Livello | Protegge da | Limite |
|---------|-------------|--------|
| **Bucket policy** (Spaces) | Cancellazione: nessuna chiave può cancellare dal bucket — verificato sul campo, "delete failed" anche con una chiave fullaccess | Chi ha una chiave con permessi di gestione **può riscrivere la policy**; e `PutObject` resta permesso, quindi un backup si può **sovrascrivere** |
| **Bucket lock** (Cloudflare R2) | Cancellazione *e* sovrascrittura, per la durata della retention, chiunque sia a chiedere | Va configurato una volta sola sul bucket (vedi sotto); finché i segreti `R2_*` non ci sono, la copia non parte |
| **Cifratura GPG** | Lettura: i dump sono illeggibili senza passphrase | Se si perde la passphrase si perdono i backup: sta nei secret GitHub e va tenuta anche altrove |
| **Verifica del restore** | Backup che esistono ma non si ripristinano | Vedi `verifica-restore.yml`: gira ogni lunedì e apre una issue se l'ultimo dump non torna su |

> Su DO Spaces il versioning è dichiarato dallo script di setup, ma DigitalOcean
> non offre né Object Lock né versioning con le garanzie di S3: non dare per
> scontato che una versione precedente esista. La copia davvero immutabile è
> quella su R2.

### La copia fuori sede (Cloudflare R2)

Serve perché tutto il resto vive dentro un solo account DigitalOcean: chi ne
ottiene le chiavi con permessi di gestione arriva anche ai backup. Le credenziali
R2 stanno su Cloudflare, quindi i due perimetri non si toccano.

Si configura una volta sola:

1. Su Cloudflare → R2 → crea il bucket (es. `sito-savino-backup-offsite`), regione
   automatica.
2. Applica la regola di retention — impedisce cancellazione **e** sovrascrittura:
   ```bash
   npx wrangler r2 bucket lock add sito-savino-backup-offsite \
     --name retention-db --prefix db/ --retention-days 90
   npx wrangler r2 bucket lock list sito-savino-backup-offsite
   ```
   Attenzione: un bucket con regole di lock **non si può svuotare** finché le
   regole ci sono. È esattamente lo scopo, ma va saputo prima.
   Il lock impedisce di cancellare, **non fa scadere niente**: senza una regola
   di lifecycle i dump restano su R2 per sempre. Si aggiunge una scadenza che
   cada *dopo* la fine del lock (prima verrebbe rifiutata dal lock stesso):
   ```bash
   npx wrangler r2 bucket lifecycle add sito-savino-backup-offsite \
     scadenza-db db/ --expire-days 100
   npx wrangler r2 bucket lifecycle list sito-savino-backup-offsite
   ```
   (la sintassi degli argomenti è cambiata fra le versioni di wrangler:
   `npx wrangler r2 bucket lifecycle add --help` in caso di errore). Per
   `media/` **nessuna scadenza**, di proposito: è lo specchio dei file di
   produzione copiato con `--ignore-existing`, e un file scaduto tornerebbe
   solo al giro della domenica successiva — una settimana di buco su una foto
   che in produzione c'è ancora.
3. Crea un token R2 con permesso di scrittura **solo su quel bucket** e aggiungi
   quattro secret al repository: `R2_ACCOUNT_ID`, `R2_BUCKET`,
   `R2_ACCESS_KEY_ID`, `R2_SECRET_ACCESS_KEY`.

Finché i secret non ci sono, `backup-db.yml` salta il passo e lo scrive nel log:
il backup su Spaces continua a funzionare, semplicemente resta in una copia sola.

Dalla stessa configurazione passano anche i **media**: `backup-media.yml` ha un
job che copia le foto dalla produzione a `media/` nello stesso bucket, con la
regola `retention-media` a 30 giorni. Si copia con `--ignore-existing`, e non
per fretta: con la regola attiva riscrivere un file gia' copiato viene
**rifiutato**, e senza quell'opzione rclone ci riproverebbe a ogni giro facendo
fallire il job. I file di medialibrary non cambiano contenuto a parita' di
nome — una foto sostituita prende un percorso nuovo — quindi non si perde
nulla.

**Provato sul campo il 18/09/2026**, sul backup vero appena caricato (4,75 MB):

| Tentativo | Esito |
|---|---|
| Rilettura dell'oggetto | riuscita, byte identici all'originale |
| **Sovrascrittura** | **rifiutata**: `The object is locked by the bucket policy` (codice 10069) |
| **Cancellazione** | nessun effetto: l'oggetto è ancora lì, identico |

> Attenzione al secondo caso: `wrangler r2 object delete` stampa **"Delete complete."**
> e restituisce 0 anche quando la regola impedisce la cancellazione. Il file non
> viene toccato — lo si verifica rileggendolo — ma il messaggio dice il
> contrario. Non fidarsi dell'output: controllare che l'oggetto ci sia ancora.

---

## Setup Iniziale

### Prerequisiti

- Account DigitalOcean con accesso all'API
- Repository GitHub con GitHub Actions abilitato
- AWS CLI installato localmente (`brew install awscli`)

### Step 1 — Crea API Key Full-Access (admin)

1. Vai su **DigitalOcean → Settings → API → Spaces Keys**
2. Clicca **Generate New Key**
3. Nome: `backup-admin` (sarà usata solo localmente per il setup)
4. Salva Access Key e Secret in un posto sicuro

### Step 2 — Configura AWS CLI locale

```bash
aws configure --profile do-admin
# AWS Access Key ID:     <backup-admin-access-key>
# AWS Secret Access Key: <backup-admin-secret>
# Default region name:   fra1
# Default output format: json
```

### Step 3 — Esegui lo script di setup

```bash
cd /path/to/sito-savino
./scripts/setup-backup-space.sh
```

Questo script:
- ✅ Crea il bucket `sito-savino-backups`
- ✅ Abilita il versioning
- ✅ Applica la Bucket Policy (Deny Delete)
- ✅ Configura le lifecycle rules
- ✅ Verifica che la protezione anti-cancellazione funzioni

### Step 4 — Crea API Key per il Backup (limitata)

1. Vai su **DigitalOcean → Settings → API → Spaces Keys**
2. Clicca **Generate New Key**
3. Nome: `backup-writer`
4. Salva Access Key e Secret

> ⚠️ Questa key sarà usata da GitHub Actions. Anche se compromessa, la Bucket Policy impedisce la cancellazione dei file.

### Step 5 — Configura GitHub Secrets

Vai su **GitHub → Repository → Settings → Secrets and variables → Actions** e aggiungi:

#### Secrets per il Backup DB

| Secret | Valore |
|--------|--------|
| `BACKUP_DB_HOST` | Hostname MySQL (es. `db-mysql-fra1-xxxxx-do-user-xxxxx-0.b.db.ondigitalocean.com`) |
| `BACKUP_DB_PORT` | `25060` |
| `BACKUP_DB_USER` | `doadmin` (o il tuo utente) |
| `BACKUP_DB_PASSWORD` | Password del database |
| `BACKUP_DB_NAME` | Nome del database |
| `BACKUP_GPG_PASSPHRASE` | Una passphrase lunga e complessa (min 32 caratteri) |
| `DO_BACKUP_SPACES_KEY` | Access Key della key `backup-writer` |
| `DO_BACKUP_SPACES_SECRET` | Secret Key della key `backup-writer` |

#### Utente del dump

Il workflow usa l'utente scritto in `BACKUP_DB_USER`, che secondo questa
guida è `doadmin` (il valore reale sta solo nel secret): funziona, ma è
l'amministratore del cluster, e la sua password vive su GitHub. Se si vuole un
utente dedicato di sola lettura, i privilegi che servono a `mysqldump` 8 con le
opzioni del workflow (`--single-transaction --routines --triggers --events
--no-tablespaces --set-gtid-purged=OFF`) sono:

```sql
CREATE USER 'backup_savino'@'%' IDENTIFIED BY '<password forte>';
GRANT SELECT, SHOW VIEW, TRIGGER, EVENT ON defaultdb.* TO 'backup_savino'@'%';
GRANT SHOW_ROUTINE ON *.* TO 'backup_savino'@'%';  -- MySQL >= 8.0.20, per --routines
```

- `SELECT`: i dati; `SHOW VIEW`: le viste; `TRIGGER`: `--triggers`; `EVENT`:
  `--events`; `SHOW_ROUTINE`: `--routines` (senza, le procedure degli altri
  utenti escono vuote o il dump si ferma).
- **`LOCK TABLES` non serve**: con `--single-transaction` il dump legge da una
  transazione consistente invece di bloccare le tabelle.
- **`PROCESS` non serve** grazie a `--no-tablespaces`: da MySQL 8.0.21 senza
  quell'opzione mysqldump interroga i tablespace e si ferma con *Access denied;
  you need the PROCESS privilege*. `--no-tablespaces` è nel workflow dal
  26/09/2026.
- `RELOAD`/`FLUSH_TABLES` servirebbero solo con `--source-data` o GTID attivi
  nel dump: il workflow usa `--set-gtid-purged=OFF`.

Il cambio d'utente non è stato fatto: prima di passarci, lanciare il workflow a
mano con il nuovo utente e far girare `verifica-restore.yml` sul dump prodotto.

#### Secrets per il Backup Media

| Secret | Valore |
|--------|--------|
| `DO_PROD_SPACES_KEY` | Access Key per leggere il bucket di produzione |
| `DO_PROD_SPACES_SECRET` | Secret Key per il bucket di produzione |

### Step 6 — Trusted Sources del DB: nessun intervento a mano

`backup-db.yml` aggiunge da solo l'IP del runner alle Trusted Sources del cluster prima del dump e lo toglie alla fine, anche se il dump fallisce (serve il secret `BACKUP_DO_DB_TOKEN`).

> ⚠️ **Mai** aggiungere gli intervalli di IP di GitHub né lasciare il database aperto: sono indirizzi condivisi da chiunque usi GitHub Actions.

### Step 7 — Attiva MFA sull'account DO

1. Vai su **DigitalOcean → Account → Security**
2. Abilita **Two-Factor Authentication**
3. Usa un'app authenticator (non SMS)

Questo protegge la Bucket Policy e il bucket stesso dall'accesso non autorizzato al pannello DO.

### Step 8 — Genera la passphrase GPG

Genera una passphrase sicura:

```bash
# Genera una passphrase random di 64 caratteri
openssl rand -base64 48
```

**⚠️ IMPORTANTE**: Salva questa passphrase in un posto sicuro e separato (password manager, cassaforte). Senza di essa, i backup del DB sono irrecuperabili.

---

## Come Funziona

### Backup Database (Giornaliero)

```
MySQL → mysqldump → gzip (-90%) → GPG AES-256 → DO Spaces Backup
                                                  + checksum SHA-256
```

**Schedule**: Ogni giorno alle 03:00 UTC (05:00 CEST)  
**Workflow**: `.github/workflows/backup-db.yml`  
**Path su Spaces**: `db/YYYY/MM/backup-YYYY-MM-DDTHHMMSSZ.sql.gz.gpg`

### Backup Media (Settimanale)

```
DO Spaces Produzione → rclone copy → DO Spaces Backup
                       (solo nuovi/modificati, no delete)
```

**Schedule**: Ogni domenica alle 04:00 UTC (06:00 CEST)  
**Workflow**: `.github/workflows/backup-media.yml`  
**Path su Spaces**: `media/...` (stessa struttura del bucket di produzione)

### Notifiche

In caso di fallimento di un backup, viene creata automaticamente una **GitHub Issue** con label `backup` e `urgente` contenente il link ai log del workflow. Vale anche per un job fermato dal tetto di `timeout-minutes`, che GitHub conclude "cancelled" e non "failure": fino al 26/09/2026 `backup-db.yml` guardava solo `failure()` e un dump andato in timeout non avvisava nessuno.

Il sito visto da fuori lo controlla `sorveglianza-sito.yml`, **una volta l'ora**: per un controllo più fitto conviene un monitor esterno gratuito (UptimeRobot, Better Stack) su `/up`, che non consuma minuti di Actions (docs/INFRASTRUCTURE.md §9).

---

## Restore

### Restore Database

#### Opzione 1: Script automatico

```bash
# Lista backup disponibili
./scripts/restore-db.sh

# Restore dell'ultimo backup
./scripts/restore-db.sh --latest

# Restore di un backup specifico
./scripts/restore-db.sh --date 2026-06-15
```

Lo script chiede interattivamente:
- Credenziali del database target
- Passphrase GPG
- Conferma esplicita (`SI-RESTORE`)

#### Opzione 2: Restore manuale

```bash
# 1. Scarica il backup
aws --profile do-admin --endpoint-url https://fra1.digitaloceanspaces.com \
    s3 cp s3://sito-savino-backups/db/2026/06/backup-2026-06-15T030000Z.sql.gz.gpg .

# 2. Decifra
gpg --decrypt --output backup.sql.gz backup-2026-06-15T030000Z.sql.gz.gpg

# 3. Decomprimi
gunzip backup.sql.gz

# 4. Importa
mysql -h <host> -P <port> -u <user> -p <database> < backup.sql
```

### Restore Media

```bash
# Installa rclone se non presente
brew install rclone

# Configura il remote di backup in ~/.config/rclone/rclone.conf
# (vedi il workflow backup-media.yml per la configurazione)

# Copia i media dal backup alla produzione
rclone copy do-backup:sito-savino-backups/media/ do-prod:sito-savino-assets-2026/
```

---

## Verifica Integrità

### Verifica automatica del restore (settimanale)

`verifica-restore.yml` gira ogni lunedì alle 04:30 UTC e fa la sola cosa che
dice davvero se un backup è buono: lo **ripristina**. Scarica l'ultimo dump,
controlla il checksum, lo decifra, verifica che mysqldump l'abbia chiuso, lo
carica in un MySQL di servizio e poi guarda dentro — numero di tabelle, presenza
di quelle senza cui il sito non esiste, righe in `pages`, `players`,
`site_settings`, `menu_items`, e qual è l'ultima migrazione presente. Fallisce
anche se l'ultimo backup ha più di 36 ore, che vuol dire che il giornaliero si è
fermato. Su fallimento apre una issue etichettata `urgente`.

Lo fa per **entrambe le copie**, in due job paralleli: `spaces` e `r2`. Il
backup notturno della copia su R2 controlla solo la dimensione; è il job `r2`
a dire che la copia fuori sede si scarica, si decifra e si ripristina. Senza i
segreti `R2_*` quel job fallisce invece di ripiegare su Spaces. Il token R2
deve poter anche leggere ed elencare il bucket, non solo scriverci.

Non tocca la produzione: legge dal bucket e scrive in un container che muore a
fine job. Si lancia anche a mano:

```bash
gh workflow run verifica-restore.yml --repo MarcoVanzo/Sito_Savino --ref main
```

### Verifica del singolo file (manuale)

```bash
# Verifica l'ultimo backup
./scripts/verify-backup.sh

# Verifica un backup specifico
./scripts/verify-backup.sh 2026-06-15
```

Lo script verifica:
- ✅ Checksum SHA-256
- ✅ Decifratura GPG
- ✅ Decompressione gzip
- ✅ Validità del file SQL (header, tabelle, completamento)

### Verifica protezione anti-cancellazione

```bash
# Questo comando DEVE fallire con "Access Denied"
aws --profile do-admin --endpoint-url https://fra1.digitaloceanspaces.com \
    s3 rm s3://sito-savino-backups/db/2026/06/backup-2026-06-15T030000Z.sql.gz.gpg

# Output atteso: delete failed: ... An error occurred (AccessDenied)
```

### Verifica che il bucket non sia aperto a chi non ha chiavi

Fino al 26/09/2026 la bucket policy aveva anche uno statement `Allow` con
`Principal: "*"` su `PutObject`, `GetObject` e `ListBucket`: chiunque, senza
firmare la richiesta, poteva elencare e scaricare i dump cifrati e caricarci
sopra altro. Ora la policy ha solo il `Deny` delle cancellazioni; l'accesso
passa dalle chiavi di Spaces. Dopo ogni esecuzione di `setup-backup-space.sh`
(che lo controlla anche da sé):

```bash
# Tutti e tre DEVONO rispondere 403
curl -s -o /dev/null -w '%{http_code}\n' -X PUT --data prova \
    https://sito-savino-backups.fra1.digitaloceanspaces.com/prova-anonima.txt
curl -s -o /dev/null -w '%{http_code}\n' \
    'https://sito-savino-backups.fra1.digitaloceanspaces.com/?list-type=2'
curl -s -o /dev/null -w '%{http_code}\n' \
    https://sito-savino-backups.fra1.digitaloceanspaces.com/db/.keep
```

Un `200` su uno qualsiasi vuol dire che il bucket è aperto: controllare policy
e ACL dal pannello DO.

### Verifica che la retention scada davvero

I dump hanno nel nome il timestamp e non vengono mai riscritti, quindi non
diventano mai "versioni precedenti": la vecchia regola
(`NoncurrentVersionExpiration` da sola) non ne cancellava nessuno e i "90
giorni" erano per sempre. Dal 26/09/2026 `db/` ha `Expiration: 90 giorni`.

```bash
aws --profile do-admin --endpoint-url https://fra1.digitaloceanspaces.com \
    s3api get-bucket-lifecycle-configuration --bucket sito-savino-backups
```

Dopo il primo giro utile (Spaces applica il lifecycle una volta al giorno)
nessun oggetto di `db/` deve avere più di 91 giorni. Se ne restano, è il
`Deny` di `DeleteObject` della policy che blocca anche il lifecycle: su S3
le scadenze non passano dalla policy, su Spaces non è documentato.

### Trigger manuale dei workflow

Vai su **GitHub → Actions → Backup Database (o Media) → Run workflow** per eseguire un backup manuale in qualsiasi momento.

---

## Costi

| Elemento | Stima Mensile |
|----------|--------------|
| DO Spaces backup bucket (minimo) | $5.00 |
| Storage aggiuntivo (>250GB) | $0.02/GB |
| Transfer (intra-DC, gratis) | $0.00 |
| GitHub Actions (repo privato) | Gratis (2000 min/mese) |
| **Totale stimato** | **~$5/mese** |

---

## Troubleshooting

### Il workflow fallisce con "Connection refused" sul DB

Il database è dietro firewall e il workflow apre da solo il passaggio al proprio IP (Step 6). Se non si collega:
1. Guarda nel log il passo che aggiunge l'IP alle Trusted Sources: di solito è `BACKUP_DO_DB_TOKEN` scaduto o senza permessi.
2. Rilancia il workflow. Non aprire il firewall a mano.

### Il workflow fallisce con "Access Denied" su Spaces

Verifica che le API key configurate nei GitHub Secrets siano corrette e attive. Le key scadono se ruotate manualmente dal pannello DO.

### Non riesco a cancellare un file dal bucket di backup

**Questo è il comportamento corretto!** La Bucket Policy impedisce la cancellazione.

Se hai davvero bisogno di cancellare un file (es. per motivi legali):
1. Rimuovi temporaneamente la Bucket Policy dal pannello DO
2. Cancella il file
3. Riapplica la policy con `./scripts/setup-backup-space.sh`

### Ho perso la passphrase GPG

⚠️ **I backup del DB cifrati con quella passphrase sono irrecuperabili.** Per i backup futuri:
1. Genera una nuova passphrase
2. Aggiorna il secret `BACKUP_GPG_PASSPHRASE` su GitHub
3. Salvala in un posto sicuro

### Voglio cambiare la retention dei backup

Modifica le lifecycle rules nello script `setup-backup-space.sh` e riesegui lo
script: `Expiration.Days` per i dump (`db/`) e i manifest dei media, che non
vengono mai riscritti; `NoncurrentDays` per le versioni sovrascritte dei media.
Su R2 la scadenza è la regola di lifecycle (vedi "La copia fuori sede") e deve
restare più lunga del lock.
