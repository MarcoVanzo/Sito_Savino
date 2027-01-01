# 🔒 Sistema di Backup — Sito Savino

Dump cifrato del database ogni notte su DigitalOcean Spaces e Cloudflare R2 (con
lock), copia mensile per 12 mesi, media ogni domenica, verifica del restore ogni
lunedì e stato leggibile da fuori. Lo standard di riferimento è
[`docs/STANDARD_BACKUP_LOG.md`](docs/STANDARD_BACKUP_LOG.md); la checklist di
conformità è in fondo ([Conformità allo standard](#conformità-allo-standard)).

[![Backup Database](https://github.com/MarcoVanzo/Sito_Savino/actions/workflows/backup-db.yml/badge.svg)](https://github.com/MarcoVanzo/Sito_Savino/actions/workflows/backup-db.yml)
[![Backup Media](https://github.com/MarcoVanzo/Sito_Savino/actions/workflows/backup-media.yml/badge.svg)](https://github.com/MarcoVanzo/Sito_Savino/actions/workflows/backup-media.yml)
[![Verifica Restore](https://github.com/MarcoVanzo/Sito_Savino/actions/workflows/verifica-restore.yml/badge.svg)](https://github.com/MarcoVanzo/Sito_Savino/actions/workflows/verifica-restore.yml)

## Indice

- [Architettura](#architettura)
- [Setup Iniziale](#setup-iniziale)
- [Come Funziona](#come-funziona)
- [Backup Database (Giornaliero)](#backup-database-giornaliero)
- [Backup Database Mensile](#backup-database-mensile)
- [Backup Media (Settimanale)](#backup-media-settimanale)
- [Stato leggibile da fuori](#stato-leggibile-da-fuori)
- [Restore](#restore)
- [Verifica Integrità](#verifica-integrità)
- [Costi](#costi)
- [Troubleshooting](#troubleshooting)
- [Conformità allo standard](#conformità-allo-standard)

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
│  │             │     │   🔑 Chiave limitata al bucket      │ │
│  │  DO Spaces  │────▶│   ♻️ Lifecycle: 90gg DB, 30gg Media │ │
│  │  (media)    │copy │                                    │ │
│  └─────────────┘     │   📁 db/YYYY/MM/backup-*.gpg       │ │
│                      │   📁 db-mensili/YYYY-MM/ (400gg)   │ │
│                      │   📁 media/...                      │ │
│                      └────────────────────────────────────┘ │
│                                                             │
│  Orchestrazione: GitHub Actions (schedulato)                │
└─────────────────────────────────────────────────────────────┘
```

### Cosa protegge cosa

| Livello | Protegge da | Limite |
|---------|-------------|--------|
| **Chiave limitata + versioning** (Spaces) | Dal 31/12/2026 i workflow usano `backup-writer-limitata`, che vede solo `sito-savino-backups`: una chiave rubata non tocca gli altri bucket. Il versioning tiene le versioni sovrascritte | **Nessuna bucket policy**: DigitalOcean non ammette chiavi limitate su un bucket con policy. Chi ha la chiave può cancellare e sovrascrivere su Spaces: la copia non cancellabile è su R2 |
| **Bucket lock** (Cloudflare R2) | Cancellazione *e* sovrascrittura, per la durata della retention, chiunque sia a chiedere | Va configurato una volta sola sul bucket (vedi sotto); finché i segreti `R2_*` non ci sono, la copia non parte |
| **Cifratura GPG** | Lettura: i dump sono illeggibili senza passphrase | Se si perde la passphrase si perdono i backup: sta nei secret GitHub e va tenuta anche altrove |
| **Verifica del restore** | Backup che esistono ma non si ripristinano | Vedi `verifica-restore.yml`: gira ogni lunedì e apre una issue se l'ultimo dump non torna su o se l'ultimo mensile non si decifra |
| **Confronto col giorno prima** | Dump riusciti ma monchi (tabelle perse, permessi ridotti) | `backup-db.yml`, passo «Confronta la dimensione…»: sotto il 50% del dump precedente il run diventa rosso e apre la issue, a backup già caricato (anche su R2) ma prima dei mensili: quel dump non diventa il mensile. Confronta col solo giorno prima: una perdita che dura fa rosso il primo giorno, un calo voluto (pulizia di tabelle grandi) una volta sola. `/api/stato-backup` non lo vede |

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
aws configure --profile backup-admin
# AWS Access Key ID:     <backup-admin-access-key>
# AWS Secret Access Key: <backup-admin-secret>
# Default region name:   fra1
# Default output format: json
```

### Step 3 — Esegui lo script di setup

```bash
cd /path/to/sito-savino
AWS_PROFILE=backup-admin ./scripts/setup-backup-space.sh
```

Lo script non ha un profilo predefinito: senza `AWS_PROFILE` si ferma. Finito
il setup, revoca la chiave `backup-admin` dal pannello e togli il profilo
(`~/.aws/credentials`): ai workflow basta `backup-writer-limitata`.

Questo script:
- ✅ Crea il bucket `sito-savino-backups`
- ✅ Abilita il versioning
- ✅ Toglie una Bucket Policy eventualmente presente (con una policy le chiavi limitate non funzionano)
- ✅ Configura le lifecycle rules
- ✅ Verifica che il bucket rifiuti le richieste non firmate

### Step 4 — Crea API Key per il Backup (limitata)

1. Vai su **DigitalOcean → Settings → API → Spaces Keys**
2. Clicca **Generate New Key**
3. Nome: `backup-writer-limitata`, accesso **Limited** al solo bucket `sito-savino-backups` (Read/Write/Delete)
4. Salva Access Key e Secret nei secret del repo e nel password manager
5. Per gli script manuali (`verify-backup.sh`, `restore-db.sh`) mettila anche nel
   profilo aws locale: `aws configure --profile savino-backups` (region `fra1`)

> ⚠️ Questa key è usata da GitHub Actions. Se compromessa può cancellare e sovrascrivere su Spaces, ma solo in questo bucket: la copia su R2 resta bloccata dal lock.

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
| `DO_BACKUP_SPACES_KEY` | Access Key della key `backup-writer-limitata` |
| `DO_BACKUP_SPACES_SECRET` | Secret Key della key `backup-writer-limitata` |
| `BACKUP_DO_DB_TOKEN` | Token DO (scope database read+update) per aprire e chiudere le Trusted Sources al runner |
| `STATO_BACKUP_TOKEN` | Token per `/api/stato-backup` (il sito ne conosce solo lo sha256, vedi sotto) |
| `R2_ACCOUNT_ID`, `R2_BUCKET`, `R2_ACCESS_KEY_ID`, `R2_SECRET_ACCESS_KEY` | Copia e verifica su R2 (vedi «Bucket lock»); senza, la copia fuori sede non parte |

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

Questo protegge le chiavi e il bucket stesso dall'accesso non autorizzato al pannello DO.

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

### Backup Database Mensile

Il primo backup riuscito di ogni mese (di norma quello del giorno 1; se fallisce,
quello del giorno dopo) viene copiato **lato server** da `backup-db.yml`, passo
«Copia mensile su Spaces», sotto:

```
db-mensili/YYYY-MM/backup-YYYY-MM-DDTHHMMSSZ.sql.gz.gpg (+ .sha256)
```

- Stesso bucket `sito-savino-backups`, stessa chiave `backup-writer-limitata`: nessun
  permesso nuovo, nessun trasferimento in più (CopyObject).
- Il prefisso **non** comincia con `db/`: non rientra nella regola
  `db-backup-retention-90days` e non entra nell'elenco da cui
  `verifica-restore.yml` prende l'ultimo dump.
- Il mese è quello del dump (passo «Genera naming»), non l'ora in cui gira il
  passo: un backup lanciato alle 23:58 dell'ultimo giorno resta del suo mese.
- Si copia prima il `.sha256` e poi il dump, così un mensile non resta mai senza
  checksum (il passo su R2 lo scarica). Il passo rilegge il mensile del mese
  (dimensione > 500 byte, `.sha256` presente) a ogni giro; se manca, è vuoto o
  non ha il checksum, il job fallisce e apre la issue `urgente`.
- **Pulizia**: il workflow non cancella i mensili. La scadenza è la regola lifecycle
  `db-mensili-retention-400days` di `scripts/setup-backup-space.sh` (12 mensili
  più quello in corso, §4 dello standard: scadenza 13 mesi), applicata il
  31/12/2026 rilanciando lo script (vedi [Conservazione e lock](#conservazione-e-lock)).
  Se risultano più di 14 mesi, il workflow scrive un avviso.
- **Anche su R2**, passo «Copia dei mensili su Cloudflare R2»: stesso percorso nel
  bucket offsite. Il passo controlla gli ultimi 12 mesi più quello in corso, copia
  solo i file mancanti (dopo aver verificato lo SHA-256) e confronta le dimensioni.
  Non riscrive mai un file già presente. Le copie diventano non cancellabili solo
  con la regola di lock (vedi [Conservazione e lock](#conservazione-e-lock)).

Ripristino da un mensile: come il restore manuale più sotto, con il percorso
`s3://sito-savino-backups/db-mensili/YYYY-MM/…`; `scripts/restore-db.sh` e
`scripts/verify-backup.sh` guardano solo `db/`.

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

Lo stato complessivo, con l'esito rosso del §6, è anche in JSON su
`/api/stato-backup` ([Stato leggibile da fuori](#stato-leggibile-da-fuori)).

Il sito visto da fuori lo controlla `sorveglianza-sito.yml`, **una volta l'ora**: per un controllo più fitto conviene un monitor esterno gratuito (UptimeRobot, Better Stack) su `/up`, che non consuma minuti di Actions (docs/INFRASTRUCTURE.md §9).

---

## Stato leggibile da fuori

`GET https://savinodelbenevolley.it/api/stato-backup` (pubblico, senza cache)
risponde con lo schema del §5 dello standard: solo date, esiti e dimensioni,
niente nomi di bucket, file o host. Esempio (valori finti):

```json
{
  "sistema": "sito-savino",
  "ultimo_backup": "2026-12-30T03:06:10Z",
  "ultimo_backup_cloud": {"spaces": "2026-12-30T03:06:10Z", "r2": "2026-12-30T03:06:10Z"},
  "ultima_copia_immutabile": "2026-12-30T03:06:10Z",
  "ultima_prova_ripristino": "2026-12-28T04:40:00Z",
  "esito_prova_ripristino": "ok",
  "esito": "verde",
  "motivo": null,
  "dimensione_ultimo_backup": 16480625,
  "ultimo_backup_mensile": "2026-12",
  "ultimo_backup_media": {"spaces": "2026-12-27T05:10:00Z", "r2": "2026-12-27T06:00:00Z"},
  "generato_il": "2026-12-30T12:00:00Z"
}
```

Come si aggiorna:

- `backup-db.yml`, `backup-media.yml` (un passo per job: Spaces e R2) e i due
  job di `verifica-restore.yml` chiamano a fine giro
  `scripts/aggiorna-stato-backup.sh`, che fa `POST /api/stato-backup` con
  `Authorization: Bearer` e il secret **`STATO_BACKUP_TOKEN`**. Il sito conosce
  solo lo sha256 del token (**`STATO_BACKUP_TOKEN_SHA256`**, in chiaro nella
  spec: da un'impronta di 256 bit casuali il token non si ricava).
- Le date le mette il sito al momento del POST; si registrano solo le copie che
  il workflow ha **riletto** (head-object su Spaces e R2). Un aggiornamento che
  non arriva non fa fallire il backup: lascia invecchiare lo stato.
- Senza token configurato (prima dei passi manuali) i workflow lo scrivono nel
  log e vanno avanti; lo stato resta rosso per dati mancanti.
- Codice: `App\Services\StatoDeiBackup` (regole), `StatoDeiBackupController`,
  test in `tests/Feature/Observability/StatoDeiBackupLeggibileDaFuoriTest.php`.

**Quando è rosso** (§6, calcolato a ogni lettura):

| Regola | Motivo nel JSON |
|---|---|
| Nessuna destinazione (Spaces o R2) ha ricevuto il dump nelle ultime 26 ore | `nessun backup arrivato sul cloud nelle ultime 26 ore` |
| La copia su R2 (immutabile) manca da più di 26 ore | `copia immutabile assente da più di 26 ore` |
| L'ultima prova di ripristino di una delle due copie è fallita | `ultima prova di ripristino fallita (spaces/r2)` |
| La prova meno recente fra le due copie ha più di 8 giorni, o manca | `nessuna prova di ripristino negli ultimi 8 giorni su tutte le copie` |

I media sono nel JSON ma non cambiano l'esito (il §6 parla del giornaliero): un
backup media fallito apre comunque la issue `urgente`. Gli altri due canali del
§6 ci sono già: job fallito (mail di GitHub e issue `backup`+`urgente`) e badge.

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
aws --profile backup-admin --endpoint-url https://fra1.digitaloceanspaces.com \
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

### Verifica che il bucket non sia aperto a chi non ha chiavi

Fino al 26/09/2026 la bucket policy aveva anche uno statement `Allow` con
`Principal: "*"` su `PutObject`, `GetObject` e `ListBucket`: chiunque, senza
firmare la richiesta, poteva elencare e scaricare i dump cifrati e caricarci
sopra altro. Dal 31/12/2026 il bucket non ha nessuna policy; l'accesso
passa dalle chiavi di Spaces. Dopo ogni esecuzione di `setup-backup-space.sh`
(che lo controlla anche da sé):

```bash
# Tutti DEVONO rispondere 403
curl -s -o /dev/null -w '%{http_code}\n' -X PUT --data prova \
    https://sito-savino-backups.fra1.digitaloceanspaces.com/prova-anonima.txt
curl -s -o /dev/null -w '%{http_code}\n' \
    'https://sito-savino-backups.fra1.digitaloceanspaces.com/?list-type=2'
for k in db/.keep media/.keep checksums/.keep; do
  curl -s -o /dev/null -w "%{http_code} $k\n" \
    "https://sito-savino-backups.fra1.digitaloceanspaces.com/$k"
done
```

Un `200` su uno qualsiasi vuol dire che il bucket è aperto: controllare ACL
e accessi dal pannello DO.

### Verifica che la retention scada davvero

I dump hanno nel nome il timestamp e non vengono mai riscritti, quindi non
diventano mai "versioni precedenti": la vecchia regola
(`NoncurrentVersionExpiration` da sola) non ne cancellava nessuno e i "90
giorni" erano per sempre. Dal 26/09/2026 `db/` ha `Expiration: 90 giorni`.

```bash
aws --profile backup-admin --endpoint-url https://fra1.digitaloceanspaces.com \
    s3api get-bucket-lifecycle-configuration --bucket sito-savino-backups
```

Dopo il primo giro utile (Spaces applica il lifecycle una volta al giorno)
nessun oggetto di `db/` deve avere più di 91 giorni.

> **Retention reale col versioning: non verificata.** Su S3, in un bucket
> versionato `Expiration` non cancella: mette un *delete marker* e il dump
> diventa versione precedente, tolta da `NoncurrentVersionExpiration` dopo
> altri 90 giorni (quindi ~180 in tutto, con i marker che restano). La
> documentazione di Spaces (S3 Compatibility, giugno 2026) dice solo
> «time-based expiration and removing incomplete multipart uploads»: né il
> comportamento sui bucket versionati né `ExpiredObjectDeleteMarker` sono
> documentati, e lo script non li usa per non rischiare un `NotImplemented`.
> Per saperlo: `s3api list-object-versions --prefix db/` e guardare se ci
> sono versioni o marker più vecchi di 91 giorni.

### Trigger manuale dei workflow

Vai su **GitHub → Actions → Backup Database (o Media) → Run workflow** per eseguire un backup manuale in qualsiasi momento.

---

## Costi

I backup mensili aggiungono al massimo ~$0,22 l'anno (la copia su R2); lo stato
non aggiunge niente.

| Elemento | Costo |
|----------|-------|
| DO Spaces: abbonamento dell'account DigitalOcean della società, **250 GB + 1 TB di traffico per tutti i bucket** (docs/INFRASTRUCTURE.md §8) | $5,00/mese (già in essere) |
| Spaces oltre i 250 GB | $0,02/GB (non raggiunto, vedi sotto) |
| Cloudflare R2: 10 GB gratuiti, poi a consumo | stimato ~$0,05/mese, ~$0,07 dal 15/03/2027 con la nuova tariffa (vedi sotto) |
| GitHub Actions | gratuito (repository pubblico) |
| Stato `/api/stato-backup` | 0: una rotta dell'app esistente e poche righe nello store `persistente` |

**Calcolo dei mensili (30/12/2026).** Occupazione stimata di Spaces (non misurata
sul bucket): asset di produzione 11,77 GB + copia dei media 11,77 GB + `db/`
90 giorni × ~15,5 MB ≈ 1,4 GB → **≈ 25 GB su 250**.

| | Dump | Copie | Totale |
|---|---|---|---|
| Oggi | 16,5 MB (30/12; media di dicembre ~15,5 MB) | 12 | 198 MB ≈ **0,20 GB** |
| Con crescita del dump | 30 MB | 14 (400 gg: 12 + il mese in corso + uno in scadenza) | 420 MB ≈ **0,42 GB** |

25 GB + 0,42 GB ≈ 25,4 GB ≤ 250 GB → **resta nella quota inclusa, costo
aggiuntivo $0**. La copia è lato server (nessun traffico in uscita) e Spaces non
fa pagare le richieste. Il margine finisce solo se l'intero account supera i
250 GB, cioè con oltre 220 GB di media in più.

**Mensili su R2 (calcolo dell'1/1/2027).** 14 copie da 18-21 MB sono 0,25-0,30 GB,
0,42 GB con dump da 30 MB. Cloudflare arrotonda al GB intero e dal 15/03/2027 la
tariffa passa da $0,015 a $0,0185 per GB-mese: nel caso peggiore è 1 GB in più,
**$0,0185 al mese**. R2 contiene già ~13,3 GB (stima: media 11,77 + `db/` ~100
dump), oltre i 10 GB gratuiti. L'intestatario dell'account Cloudflare resta da
documentare (vedi [Conformità](#conformità-allo-standard)).

---

## Troubleshooting

### Il workflow fallisce con "Connection refused" sul DB

Il database è dietro firewall e il workflow apre da solo il passaggio al proprio IP (Step 6). Se non si collega:
1. Guarda nel log il passo che aggiunge l'IP alle Trusted Sources: di solito è `BACKUP_DO_DB_TOKEN` scaduto o senza permessi.
2. Rilancia il workflow. Non aprire il firewall a mano.

### Il workflow fallisce con "Access Denied" su Spaces

Verifica che le API key configurate nei GitHub Secrets siano corrette e attive. Le key scadono se ruotate manualmente dal pannello DO.

### Devo cancellare un file dal bucket di backup (es. per motivi legali)

Su Spaces si cancella con una chiave del team (non c'è più una policy che lo
impedisca, dal 31/12/2026); col versioning attivo va tolta anche la versione
(`aws s3api delete-object --version-id …`). La copia su R2 resta fino alla
scadenza del lock: è voluto.

### Ho perso la passphrase GPG

Sta nel password manager e nel secret `BACKUP_GPG_PASSPHRASE` di GitHub. Il secret
non si può rileggere, ma un workflow può usarlo: finché c'è, i backup si aprono
ancora. **Non sovrascriverlo.**

⚠️ Se è persa in entrambi i posti, **i backup del DB cifrati con quella passphrase
sono irrecuperabili.** Per i backup futuri:
1. Genera una nuova passphrase
2. Aggiorna il secret `BACKUP_GPG_PASSPHRASE` su GitHub
3. Salvala in un posto sicuro

### Voglio cambiare la retention dei backup

Modifica le lifecycle rules nello script `setup-backup-space.sh` e riesegui lo
script: `Expiration.Days` per i dump (`db/`) e i manifest dei media, che non
vengono mai riscritti; `NoncurrentDays` per le versioni sovrascritte dei media.
Su R2 la scadenza è la regola di lifecycle (vedi "La copia fuori sede") e deve
restare più lunga del lock.

---

## Conformità allo standard

Stato al 01/01/2027 rispetto a [`docs/STANDARD_BACKUP_LOG.md`](docs/STANDARD_BACKUP_LOG.md).
Il sito è **del cliente** (Savino Del Bene Volley, account DigitalOcean della
società): ciò che richiederebbe costi nuovi o dati su account di MV Consulting
non è stato fatto ed è indicato come «non in perimetro (sito del cliente)».

| # | Requisito | Stato | Prova |
|---|---|---|---|
| 1 | 3 copie, 2 fornitori, 1 immutabile | ✅ DB: Spaces (DigitalOcean) + R2 (Cloudflare, bucket lock `retention-db` 90 gg) + backup gestito del cluster (7 gg). Media: produzione + Spaces + R2 (lock `retention-media` 30 gg). ⚠️ Intestatario dell'account R2 non documentato: **da decidere con il cliente / Marco** | Run 52667703431 (30/12): head-object riletto su Spaces e su R2, 16.480.625 B. Lock provato il 18/09 e l'1/10 (sopra e docs/INFRASTRUCTURE.md §9) |
| 2 | Chiave dedicata, ruotabile, ≥2 copie fuori server | ⚠️ Dedicata: sì, passphrase GPG simmetrica `BACKUP_GPG_PASSPHRASE`, separata da `APP_KEY` (cifrata in `.do/app.yaml`, nessun codice le collega). Rotazione con versione nel nome (`k1`, `k2`): no. Seconda copia fuori da GitHub (password manager o PDF consegnato alla società): ✅ nel password manager dal 31/12/2026, provata aprendo il dump del giorno; la copia consegnata alla società resta da fare. `docs/INVENTARIO_CHIAVI.md`: assente. Non in perimetro (sito del cliente) | `backup-db.yml` passo «Dump…», `verifica-restore.yml` passo «Decifra»; secret aggiornato l'ultima volta il 27/06/2026 |
| 3 | Prova di ripristino settimanale con confronto righe | ⚠️ Settimanale (lunedì) da **entrambe** le copie cloud, con checksum, decifratura e ripristino in un MySQL usa e getta: sì. Confronto delle righe per tabella con un conteggio salvato al dump (`*.counts.json`): no, i controlli sono a soglia (≥ 40 tabelle, tabelle chiave presenti e non vuote). Non in perimetro (sito del cliente) | Run 52302461664 (28/12, dopo #308): 79 tabelle, pages 40, players 55, site_settings 102, menu_items 74, su Spaces e su R2 |
| 4 | 30 giornalieri + 12 mensili, lock coerente | ✅ Giornalieri: 90 gg su Spaces e R2 (più dei 30). Mensili: 12 su Spaces sotto `db-mensili/` (dal 30/12/2026), scadenza 400 gg (regola lifecycle applicata il 31/12/2026). ⚠️ Lock: `db/` su R2 è 90 gg, più lungo dei 30 consigliati: **non si tocca**. I mensili hanno una copia su R2, con lock `retention-mensili` di 365 gg e scadenza a 400 gg (applicati l'1/1/2027) | [Conservazione e lock](#conservazione-e-lock) |
| 5 | Stato leggibile senza dati personali | ✅ `GET /api/stato-backup`, schema del §5, solo date, esiti e dimensioni; aggiornato dai workflow dall'1/1/2027 (run 53153722709: «Stato pubblico dei backup aggiornato»), le prove di ripristino arrivano dal primo giro di `verifica-restore.yml` | `StatoDeiBackupLeggibileDaFuoriTest` (13 test, fra cui «non dice bucket, host né file») |
| 6 | Rosso se non arriva sul cloud | ✅ Esito rosso calcolato secondo il §6 su copie rilette dai workflow; job fallito → mail di GitHub e issue `backup`+`urgente`; badge nel README. Riga rossa nel riepilogo giornaliero (§9): il riepilogo non sta in questo repository, può leggere `/api/stato-backup` | Test del rosso: 26 ore, copia immutabile mancante, prova fallita, prova oltre 8 giorni |
| 7 | Riapplicazione cancellazioni | ❌ Nessun registro delle cancellazioni (account chiusi da `/shop/account`, newsletter revocate). `activity_logs` registra le azioni dal pannello e sta nel DB: un ripristino lo riporta indietro con il resto. Non in perimetro (sito del cliente) | — |
| 8 | Errori con avviso, audit log con conservazione, log persistenti | ⚠️ Errori: Sentry con avvisi, ma nell'organizzazione **di MV Consulting** `mv-consulting-5u` (progetti `sito-savino` e `sito-savino-browser`, PII disattivata): **da decidere con il cliente / Marco**. Errori dello scheduler via email (`AvvisoDelPianificatore`). Audit log: `activity_logs`, conservazione dichiarata **180 giorni** (`activity-log:prune --days=180`). Log Laravel: `LOG_CHANNEL=stderr` e nessun `log_destinations` in `.do/app.yaml`, quindi **persi a ogni riavvio o deploy**: **da decidere con il cliente / Marco** | `config/sentry.php`, `.do/app.yaml` (LOG_*), `routes/console.php` |

### Conservazione e lock

| Destinazione | Prefisso | Conservazione | Protezione | Rispetto allo standard |
|---|---|---|---|---|
| Spaces `sito-savino-backups` | `db/` | 90 gg (lifecycle `Expiration`) | nessuno (chiave limitata al bucket; versioning) | giornalieri ≥ 30: ok |
| Spaces `sito-savino-backups` | `db-mensili/` | 400 gg (lifecycle `db-mensili-retention-400days`, applicata il 31/12/2026) | nessuno: la copia protetta è su R2 | 12 mensili: ok |
| Spaces `sito-savino-backups` | `media/` | cumulativo; versioni sovrascritte 30 gg, manifest 90 gg | nessuno | — |
| R2 `sito-savino-backup-offsite` | `db/` | lifecycle 100 gg | lock `retention-db` 90 gg | lock più lungo dei 30 consigliati: resta così (non si accorcia) |
| R2 `sito-savino-backup-offsite` | `db-mensili/` | lifecycle `scadenza-mensili` 400 gg (applicata l'1/1/2027) | lock `retention-mensili` 365 gg (applicato l'1/1/2027) | 12 mensili con lock: ok |
| R2 `sito-savino-backup-offsite` | `media/` | senza scadenza | lock `retention-media` 30 gg | ok |

Regole per i mensili su R2, applicate l'1/1/2027 (una volta sola, non ripeterle). Il lock vale anche per i
file già presenti: da quel momento nessuno può cancellarli per un anno.

```bash
npx wrangler r2 bucket lock add sito-savino-backup-offsite \
  --name retention-mensili --prefix db-mensili/ --retention-days 365
npx wrangler r2 bucket lifecycle add sito-savino-backup-offsite \
  scadenza-mensili db-mensili/ --expire-days 400
```

Regola proposta, **da non applicare senza una decisione**: su un bucket nuovo,
`retention-db` a 30 gg con scadenza a 31.

Dopo aver applicato la regola dei mensili va verificato, come già per `db/`
(«Verifica che la retention scada davvero»), che la scadenza funzioni. Se non scadessero si accumulerebbero ~30 MB al mese:
nessun costo finché l'account resta sotto i 250 GB.

### Chiavi (solo nomi e posizione)

| Nome | Dove | A cosa serve | Se si perde |
|---|---|---|---|
| `BACKUP_GPG_PASSPHRASE` | secret del repository GitHub + password manager (verificata il 31/12/2026); copia della società da fare | cifra e decifra i dump | i dump cifrati con lei sono irrecuperabili |
| `DO_BACKUP_SPACES_KEY` / `DO_BACKUP_SPACES_SECRET` | secret GitHub (chiave Spaces `backup-writer-limitata`, solo questo bucket) + password manager | scrive e legge `sito-savino-backups` | si rigenera dal pannello DO |
| `DO_PROD_SPACES_KEY` / `DO_PROD_SPACES_SECRET` | secret GitHub | legge i media di produzione | si rigenera dal pannello DO |
| `R2_ACCOUNT_ID`, `R2_BUCKET`, `R2_ACCESS_KEY_ID`, `R2_SECRET_ACCESS_KEY` | secret GitHub | copia e verifica su R2 | token da rigenerare sull'account Cloudflare |
| `BACKUP_DB_*`, `BACKUP_DO_DB_TOKEN` | secret GitHub | dump e apertura temporanea del firewall del DB | si rigenerano dal pannello DO |
| `STATO_BACKUP_TOKEN` (nuovo) | secret GitHub | aggiorna `/api/stato-backup` | se ne genera un altro, con il suo sha256 |
| `STATO_BACKUP_TOKEN_SHA256` (nuovo) | `.do/app.yaml`, a livello d'app, in chiaro | verifica il token | — (non è un segreto) |

### Ripristino e cancellazioni

Ripristino: sezione [Restore](#restore) (giornalieri da `db/`, mensili da
`db-mensili/`). Non esiste un registro delle cancellazioni (punto 7): dopo un
ripristino in produzione i dati cancellati dopo la data del backup (account
chiusi da `/shop/account`, iscrizioni revocate) **tornano**, e non c'è una fonte
da cui ricostruirle: `activity_logs` registra solo le azioni dal pannello e sta
nello stesso DB. Oggi l'unica mitigazione è ripristinare il backup più recente
possibile e annotare la data. Non in perimetro (sito del cliente).
