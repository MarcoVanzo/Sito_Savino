# Standard backup e log — MV Consulting

> Documento identico in Klubia, MV-ERP, Sito_Savino, MV-Consulting-ERP (`docs/STANDARD_BACKUP_LOG.md`).
> Versione 1.0 — 30/12/2026. Lo standard fissa il **risultato**, non lo strumento:
> una catena che già lo soddisfa (es. script + GPG di Klubia, workflow + GPG di Sito_Savino) resta com'è.
> Lo stato di ciascun progetto rispetto allo standard sta in `docs/BACKUP.md` (o equivalente) del repo.

## 1. Copie — regola 3-2-1 con una copia immutabile
- **Tre copie** di ogni backup: la sorgente del dump (server o runner) conta solo finché il caricamento non è confermato; le tre copie stabili sono su **almeno due fornitori diversi** (es. DigitalOcean Spaces + Cloudflare R2).
- **Una copia non cancellabile**: bucket con Object Lock (R2 *bucket lock rule* o S3 Object Lock in modalità *compliance*). Una regola che vieta solo la cancellazione ma permette la sovrascrittura **non** conta come immutabile.
- Database e file caricati dagli utenti (upload/media) seguono la stessa regola; i media possono avere frequenza più bassa.

## 2. Cifratura
- Ogni backup che lascia il server è cifrato **prima** del caricamento (GPG, `age` o AES-256 con chiave da file).
- **Chiave dedicata** ai backup: mai riusare `APP_KEY`, segreti JWT/sessione, password DB o altre chiavi di autenticazione.
- **Ruotabile**: il nome del file/oggetto o un'intestazione indica la versione della chiave (`k1`, `k2`…); la procedura di ripristino prova le chiavi in ordine. Una rotazione non rende illeggibili i backup vecchi: la chiave precedente si conserva (fuori dal server) finché esistono backup cifrati con essa, cioè almeno per la conservazione più lunga (12 mesi + durata del lock).
- La chiave esiste in almeno **due posti fuori dal server** (password manager + copia offline). L'inventario chiavi (nome, posizione, cosa si perde) è in `docs/INVENTARIO_CHIAVI.md` del repo, **senza valori**.

## 3. Prova di ripristino
- **Automatica, almeno settimanale**, su un database usa e getta (runner CI o container), mai sulla produzione.
- Scarica dalla **copia cloud** (non dal file locale), decifra, ripristina, e confronta il **numero di righe per tabella** con il conteggio salvato al momento del dump (manifest `*.counts.json` o equivalente). Tolleranza zero sulle tabelle principali; differenze ammesse solo su tabelle dichiarate volatili (sessioni, code, cache).
- Esito registrato nello stato (§5) e, se rosso, avviso.

## 4. Conservazione
- **30 giornalieri + 12 mensili** (il mensile è il backup del giorno 1 del mese, o il primo disponibile).
- Le copie **infragiornaliere** (dove previste) vanno solo su destinazioni **senza lock** e si tengono **7 giorni**.
- Il **lock** della copia immutabile deve essere coerente con la conservazione:
  - giornalieri: lock ≤ 30 giorni (consigliato 30), scadenza 31 giorni;
  - mensili: prefisso separato (es. `mensili/`) con lock fino a 12 mesi e scadenza 13 mesi.
- Se un lock esistente è **più lungo** della conservazione voluta **non si tocca** (spesso non si può accorciare): si documenta la differenza nel `BACKUP.md` del progetto e si propone la regola da applicare ai **nuovi** prefissi o al prossimo bucket.

## 5. Stato leggibile da fuori
Un endpoint o file JSON pubblico (o protetto da token di sola lettura) **senza dati personali**:
```json
{
  "sistema": "nome",
  "ultimo_backup": "2026-12-30T03:05:00Z",
  "ultimo_backup_cloud": {"spaces": "…", "r2": "…"},
  "ultima_copia_immutabile": "2026-12-30T03:06:00Z",
  "ultima_prova_ripristino": "2026-12-28T04:00:00Z",
  "esito_prova_ripristino": "ok",
  "esito": "verde",
  "motivo": null
}
```
Solo date, esiti e dimensioni. Niente nomi di file con dati, host interni, chiavi.

## 6. Quando è rosso
- **Rosso** se negli ultimi 26 ore (giornaliero) nessun backup è **arrivato sul cloud** su almeno una destinazione, anche se il dump locale è riuscito.
- **Rosso** se la copia immutabile manca da più di 26 ore, o se l'ultima prova di ripristino è fallita o più vecchia di 8 giorni.
- Rosso = job CI fallito (mail di GitHub) + stato `esito: "rosso"` + riga rossa nel riepilogo giornaliero.

## 7. Cancellazioni dopo un ripristino (GDPR art. 17)
Un ripristino riporta in vita dati personali cancellati dopo la data del backup. Ogni progetto tiene un **registro delle cancellazioni** (tabella o file append-only, conservato fuori dal DB ripristinato o ricostruibile dai log) con: data, tipo di soggetto, identificativo interno, ambito (tabelle/colonne). Dopo ogni ripristino in produzione:
1. si leggono le voci del registro con data **successiva** al backup ripristinato;
2. si riapplicano con la stessa routine di cancellazione/anonimizzazione usata in origine;
3. si annota nel registro che la riapplicazione è avvenuta.
Il registro non contiene dati personali oltre l'identificativo interno.

## 8. Log
- **Errori** raccolti in un punto consultabile **con avviso** (Sentry, organizzazione MV Consulting per i progetti MV; per progetti di clienti, un account del cliente o nessun invio esterno).
- **Registro delle azioni degli utenti** (audit log) con conservazione **dichiarata** nel `BACKUP.md`/informativa (default 12 mesi; 24 mesi per azioni amministrative su dati personali se motivato).
- I log devono **sopravvivere al riavvio** del server/container: volume persistente, tabella DB o servizio esterno. `stderr` di un container senza inoltro non basta.
- Nei log niente password, token, dati sanitari o documenti; le email si mascherano dove possibile.

## 9. Riepilogo giornaliero
Una sola mail al giorno a Marco, **una riga per sistema**, inviata **sempre** (anche tutto verde), letta dagli stati del §5. Uno stato non raggiungibile è una riga «dati mancanti», non un silenzio.

## 10. Fuori dai repository
`.env`, configurazioni dei server e chiavi si salvano **cifrati** con la procedura di `ops/` (script + istruzioni), mai nei repository. Copia settimanale cifrata dei repository su R2 con lock.

## Checklist di conformità (per il BACKUP.md di ogni progetto)
| # | Requisito | Stato | Prova |
|---|---|---|---|
| 1 | 3 copie, 2 fornitori, 1 immutabile | | |
| 2 | Chiave dedicata, ruotabile, ≥2 copie fuori server | | |
| 3 | Prova di ripristino settimanale con confronto righe | | |
| 4 | 30 giornalieri + 12 mensili, lock coerente | | |
| 5 | Stato leggibile senza dati personali | | |
| 6 | Rosso se non arriva sul cloud | | |
| 7 | Riapplicazione cancellazioni | | |
| 8 | Errori con avviso, audit log con conservazione, log persistenti | | |
