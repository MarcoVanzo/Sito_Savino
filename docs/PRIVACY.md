# Privacy: la mappa tecnica

L'informativa pubblica racconta al visitatore quello che il sito fa. Questo file
dice **dove**, nel codice e nel database, quelle frasi diventano vere: serve a
chi tocca il sito, perché la volta che si aggiunge un trattamento e ci si
dimentica del testo pubblico, l'informativa comincia a dire il falso senza che
niente si rompa.

Non è un parere legale, ed è quello che va fatto leggere a chi segue la privacy
della società. I punti che aspettano una decisione non tecnica stanno in fondo.

Ultima verifica sul codice: **23 settembre 2026**.

---

## 1. Dove stanno i testi, e come si correggono

| Cosa | Dove |
| --- | --- |
| Privacy Policy e Cookie Policy (it + en) | `database/data/informative_privacy.php` |
| Lettura unica di quel file | `App\Support\TestiDelleInformative` |
| Pagine pubbliche | `pages` con slug `privacy-policy` e `cookie-policy`, template `Public/ContentPage` |
| Elenco dei cookie in fondo alla Cookie Policy | `database/data/cookie_rilevati.json` (scansione) descritto da `database/data/catalogo_cookie.json` |
| Versione dell'informativa a cui si lega il consenso | `versione` della `cookie-policy` in `database/data/informative_privacy.php`, letta da `App\Models\ConsensoCookie::versione()` |
| Informativa comunicazioni promozionali e informativa fornitori (it + en) | `database/data/informative_da_documento.php`, letto da `App\Support\InformativeDaDocumento`; pagine `informativa-comunicazioni-promozionali` e `informativa-fornitori` (dal 26/09/2026, prima erano PDF) |
| Documenti PDF di governance | Impostazioni → Documenti Legali, gruppo `legal`, file in `legal/` su Spaces |

**I testi in produzione si correggono con una migrazione a guardie**, mai con un
`update` diretto: la redazione può averli già riscritti dal pannello, e in quel
caso la sua versione vince. La guardia è una delle `firme` del file dati — una
frase che solo una versione precedente conteneva, e che quindi non compare nel
testo attuale (lo verifica `tests/Unit/Support/FirmeDeiTestiLegaliTest.php`).

Le `firme` sono **cumulative**: pubblicando una revisione si aggiunge la frase
della versione che se ne va e non si toglie niente, altrimenti una migrazione
vecchia che gira su un database nuovo non riconoscerebbe più niente da
correggere. Esempi: `2026_09_22_120000_le_informative_dicono_quello_che_il_sito_fa`,
`2026_09_23_110000_le_informative_dicono_anche_dei_volti`.

Il testo non si duplica altrove. `PageSeeder` e `database/data/content_translations_en.php`
ne tenevano una copia ferma al 2025 — quella che diceva "esclusivamente cookie
tecnici" mentre il sito caricava Google Analytics, con un indirizzo sbagliato e
un indirizzo email che non esiste: ogni ambiente nuovo, e il database dei test,
nascevano con quella. Ora il seeder legge `TestiDelleInformative::contenuto()`.

**La versione del consenso è la data della Cookie Policy** (dal 20/10/2026).
Ogni revisione pubblicata della Cookie Policy porta una `versione` nuova nel
file dati, uguale alla frase «È aggiornata al …» (lo verifica
`tests/Unit/Support/VersioniDelleInformativeTest.php`), e il banner ricompare a
tutti: è ciò che la policy promette. Fino ad allora era una costante a parte,
`ConsensoCookie::VERSIONE`, e la revisione del 2 ottobre è uscita senza
alzarla. Un ritocco di stile che non deve far tornare il banner non è una
revisione: non cambia la data.


### L'informativa del sito è la pagina, non un PDF

Il footer chiedeva `legalDocs.privacy_policy` e ripiegava sulla pagina solo se
il PDF mancava. I PDF c'erano: da ogni pagina del sito il link "Privacy Policy"
apriva un documento, mentre il banner dei cookie e le caselle di newsletter,
registrazione e checkout facevano accettare la pagina. Due informative diverse
per lo stesso sito, e in prima fila la peggiore — perché
`Informativa Cookie.pdf` era quella del **vecchio WordPress**: elencava i cookie
del plugin GDPR Cookie Consent, di AddThis e di Universal Analytics
(`_gat_gtag_UA_80836627_23`), che qui non esistono, e non nominava il pixel di
Meta, che invece c'è.

Dal 23/09/2026 `SiteFooter.vue` punta sempre alle pagine. Dal 26/09/2026 anche
l'informativa promozionale e quella fornitori sono pagine
(`/informativa-comunicazioni-promozionali`, `/informativa-fornitori`, testi in
`database/data/informative_da_documento.php`): in Documenti Legali restano solo
i documenti di governance.

### I documenti in `legal/`, uno per uno

| File | Che cos'è | Stato |
| --- | --- | --- |
| `Informativa Cookie.pdf` | cookie del vecchio sito WordPress | **ritirata** dal pannello; il file resta su Spaces, non lo linka più nessuno |
| `Informativa generale Privacy.pdf` | invio di informazioni e promozioni via email, social, WhatsApp | dal 26/09/2026 è la pagina `informativa-comunicazioni-promozionali`; il PDF resta su Spaces come originale |
| `Informativa-Fornitori.pdf` | informativa privacy per clienti e fornitori | dal 26/09/2026 è la pagina `informativa-fornitori` (senza il modulo di firma); il PDF resta su Spaces come originale |
| `Protocollo-1-Codice-di-condotta.pdf` | codice di condotta e tutela minori | valido; è anche il documento che disciplina immagini e dati biometrici (sotto) |
| `Protocollo-2-…`, `Protocollo-3-…`, `Modello-Organizzativo_compressed.pdf` | governance | validi, non riguardano il sito |

Footer e pagina Safeguarding prendono i quattro documenti di governance dallo
stesso posto, Documenti Legali (dal 26/09/2026; prima Safeguarding ne teneva
una copia propria, che restava indietro a ogni aggiornamento).

### Quello che i documenti dicono e l'informativa no

Il Codice di condotta contiene due regole che riguardano da vicino il
riconoscimento dei volti (§4):

- i **dati biometrici** «possono essere trattati solo previo libero ed esplicito
  consenso dell'interessato, manifestato **in forma scritta**». È esattamente la
  base che l'informativa dichiara;
- la Società «fermo restando il preventivo consenso raccolto all'atto
  dell'iscrizione/tesseramento, può pubblicare fotografie ritraenti i tesserati».
  Quel consenso copre la **pubblicazione dell'immagine**, non il trattamento
  biometrico: sono due cose distinte, e la seconda va raccolta a parte;
- per i tesserati **minori**, immagini e video si usano solo «acquisendo le
  necessarie autorizzazioni da coloro che esercitano la responsabilità
  genitoriale».

**Chi contattare e come si chiama il titolare.** Fino al 26/09/2026 i
documenti non concordavano fra loro né con il sito; da quando l'informativa
promozionale e quella fornitori sono pagine (testi corretti in
`database/data/informative_da_documento.php`), la discordanza resta solo nel
Codice di condotta:

| Dove | Contatto | Titolare |
| --- | --- | --- |
| Pagine del sito: Privacy, Cookie, comunicazioni promozionali, fornitori | **`privacy@savinodelbenevolley.it`** | **Pallavolo Scandicci Savino Del Bene Società Sportiva Dilettantistica a Responsabilità Limitata** |
| Codice di condotta (PDF) | `privacy@pallavoloscandiccissd.it` | PALLAVOLO SCANDICCI VOLLEY SRL |

I PDF originali delle due informative (su Spaces, non più linkati) scrivevano
«ssdrl» e, per l'elenco dei paesi extra-SEE del promozionale,
`privacy@savinodelbene.com`, che è il dominio della Spa: le pagine li hanno
sostituiti con la ragione sociale per esteso e con la casella del sito.

**La ragione sociale giusta è la prima**, confermata il 23/09/2026: gli altri
documenti la abbreviavano («ssdrl», i PDF originali) o la scrivono diversa
(«PALLAVOLO SCANDICCI VOLLEY SRL», il Codice di condotta). Fino a quel giorno l'informativa del sito diceva «Savino Del Bene
Volley S.S.D. a r.l.», che è il nome con cui la squadra gioca e non la
denominazione di nessuno: in un'informativa il titolare va per esteso, perché è
la persona giuridica verso cui si esercitano i diritti. Il copyright del footer
continua invece a usare il nome d'uso, e va bene così.

**La casella dei diritti è `privacy@savinodelbenevolley.it`**, confermata il
23/09/2026: è la stessa che indicano l'informativa fornitori e quella
promozionale. Non è `contact.email` (`info@`), che è il recapito generale del
sito e resta dov'è — footer, pagina Contatti, modulo contatti. Resta fuori
solo il Codice di condotta, che manda a `privacy@pallavoloscandiccissd.it`: è
un PDF, si corregge da dove è stato scritto.

Gli altri dati del titolare stanno nelle impostazioni, gruppo `contact`
(`legal_cf`, `legal_piva`, `legal_sdi`, `pec`, `address`) e sono corretti.

---

## 2. Che cosa il sito tratta davvero

| Dato | Dove finisce | Chi lo scrive | Per quanto, e chi lo applica |
| --- | --- | --- | --- |
| IP, browser, pagina | log del server; `sessions.ip_address`, `sessions.user_agent` | Laravel | sessione: 8 h di inattività (`SESSION_LIFETIME=480` in `.do/app.yaml`) |
| Messaggi del modulo contatti | `contact_messages` | `ContactRequest` | 24 mesi dalla data del messaggio (`messaggi:pota`, settimanale) |
| Accrediti stampa (nome, telefono, testata, ruolo, gara) | `contact_messages` + `extra_data` | `PressAccreditationRequest` | idem, riga intera |
| Iscritti alla newsletter (email, nome, IP della richiesta, data di conferma) | `newsletter_subscribers`, poi ActiveCampaign **solo dopo la conferma** (doppio opt-in, `confermato_il`) e mai dopo la disiscrizione (il job rilegge la riga); al massimo tre email di conferma al giorno per indirizzo (chiave con l'impronta dell'email) | `NewsletterRequest`, `NewsletterSubscriber::conferma`, `SyncNewsletterToActiveCampaign` | fino alla disiscrizione (dal sito, dal pannello o da ActiveCampaign): nome e IP si azzerano subito, email e date restano 24 mesi come prova; una richiesta mai confermata 30 giorni (`model:prune`, `NewsletterSubscriber::prunable`). Il testo accettato sta in `versioni_testi_consenso` |
| Aperture e clic della newsletter, per iscritto (pixel e link tracciati di ActiveCampaign) | ActiveCampaign | consenso dato all'iscrizione; revoca del solo tracciamento dal Preference Center di ActiveCampaign (modulo 10, campo 28, link nel footer di ogni campagna) — linee guida del Garante del 17/04/2026, procedura per la redazione in `docs/ANALYTICS.md`. La colonna `newsletter_subscribers.tracciamento_revocato_il` è inutilizzata dal 26/09/2026 (nessuna riga valorizzata in produzione): resta solo perché la migrazione è già applicata | finché iscritto; il pixel lo spegne la redazione per campagna (segmento «Newsletter - SENZA tracciamento»), ActiveCampaign non lo fa per contatto; nelle automazioni il pixel di apertura è spento |
| Ordini: nome, indirizzi, telefono, codice fiscale | `orders`, `order_items` | `StoreCheckoutRequest` | 10 anni (obbligo fiscale) |
| Statistiche dello shop (pagine viste, ordini avviati e conclusi) | `shop_events` | `TrackShopPageView`, `CheckoutController`, webhook | senza IP né sessione dal 02/10/2026 (le visite anche senza utente): si conta la pagina, non chi la guarda |
| Dichiarazioni di recesso (nome, email, numero d'ordine, articoli, data e ora) | `richieste_di_recesso` | `RecessoController` (art. 54-bis) | 10 anni dall'invio se agganciate a un ordine (prova del recesso, prescrizione del rimborso, art. 2946 c.c.), 12 mesi se il numero non corrisponde a nessun ordine (`model:prune`, `RichiestaDiRecesso::prunable`) |
| Offerte d'asta | `bids` | `BidService` | con l'asta; in pagina il nome esce abbreviato (`AuctionService::maskUsername`) |
| Account dello shop | `users`, `password_histories` | registrazione | finché attivo; il cliente lo esporta e lo cancella da `/shop/account` (`AccountController`, `DatiDelCliente`). Alla cancellazione le righe di `activity_logs` che lo riguardano perdono dati e IP, il cliente Stripe (se c'è) si cancella, e gli ordini — che restano per l'obbligo fiscale — ricevono nome ed email dell'account dove non li avevano (`guest_name`/`guest_email`: l'ordine d'asta non li valorizza), per spedizione, rimborso e recesso (`DatiDelCliente::cancella`). L'esportazione comprende gli ordini da ospite con la stessa email solo se l'email è verificata, e il carrello |
| Carrelli | `carts`, `cart_items` | | 7 giorni (`carts:prune-expired`, `Cart::prunable`) |
| Prova del consenso ai cookie (scelta, azione, versione, impronta dei testi visti, lingua, browser, impronta dell'IP) | `consensi_cookie` + `versioni_testi_consenso` | `ConsensoCookieController`, `CatenaDeiConsensi` | 24 mesi (`consensi:pota`, settimanale); catena controllata da `consensi:verifica`; i testi non si cancellano |
| Chi ha modificato cosa nel pannello (solo staff: dal 02/10/2026 niente dati dei clienti) | `activity_logs` | `LogsActivity` | 180 giorni (`activity-log:prune --force`, settimanale: fino al 02/10/2026 falliva) |
| Fotografie e persone ritratte | `media`, `gallery_images`, `gallery_image_person` | redazione + `AnalyzeGalleryImageJob` | finché la foto resta pubblicata |
| Impronte dei volti di atlete e staff | **fuori dal database**: nel Postgres di CompreFace | pannello → `FacialRecognitionService::addFaceExample` | finché il consenso regge; alla revoca si cancella il soggetto |

**Nel registro dei consensi non c'è l'indirizzo IP**, solo un'impronta
salata con `CONSENSI_SALE` (`ConsensoCookie::improntaDi`; ripiego su
`APP_KEY` finché la variabile manca). È pseudonimizzata, non anonima: con il
sale si confronta un IP noto, ed è per questo che il sale non è `APP_KEY`
(finita nella storia del repo) e non si cambia. È una prova di consenso
(art. 7 §1; EDPB 05/2020 §107-108: come, quando e con quali informazioni),
non un registro statistico: non aggiungerci altro.

---

## 3. Chi riceve i dati, e dove si vede nel codice

| Destinatario | Cosa riceve | Dove |
| --- | --- | --- |
| DigitalOcean | hosting, database, file (Spaces, `fra1`) | `.do/app.yaml` |
| PayPal | pagamenti | `config/services.php` → `paypal` |
| Stripe | pagamenti dello shop e delle aste (live dal 01/10/2026) e verifica della carta per fare offerte, che crea un cliente Stripe con nome ed email (`StripeCustomerService`), cancellato con l'account | `services.stripe` |
| Resend | email di servizio, **attivo dal 25/09/2026** | `services.resend`, `MAIL_MAILER` |
| Sentry | diagnostica degli errori: indirizzo della pagina, tipo di browser e traccia tecnica del guasto, del server e (dal 25/09/2026) del browser. **Non** l'IP né l'utente (`send_default_pii` a `false`, `sendDefaultPii: false`), **non** i parametri delle query (`sql_bindings` a `false`). Gli errori del browser passano dal tunnel `/api/diagnostica`: il browser non contatta Sentry, che vede solo l'IP del server. Nessun cookie né storage, quindi niente consenso. Progetto nella regione europea | `config/sentry.php`, `SENTRY_LARAVEL_DSN`, `resources/js/diagnostica.js`, `SentryTunnelController` |
| ActiveCampaign | newsletter | `services.activecampaign` |
| Google Ireland | GA4, **solo dopo il consenso statistico** | `resources/js/analytics.js` |
| Meta Platforms Ireland | pixel, **solo dopo il consenso marketing** (`META_PIXEL_REQUIRES_CONSENT`, predefinito `true`); contitolare per raccolta e trasmissione (art. 26), l'informativa linka il Controller Addendum di Meta dal 20/10/2026 | `resources/js/meta-pixel.js` |
| Google (Maps), YouTube, Vimeo, Twitch, Dailymotion | l'IP di chi carica la mappa o un video: solo col consenso di marketing o dopo un clic sul segnaposto (`ContenutoIncorporato.vue`) | `Societa/Palazzetto.vue`, `LiveStreamModal.vue`, `PageMediaTail.vue` |

**Il poco che riceve Sentry è configurazione, non fortuna.** `send_default_pii`
e `sql_bindings` sono due `env()` con predefinito `false`: restano spenti finché
nessuno li accende, e l'informativa promette esattamente quello che quei due
valori garantiscono. Accenderli — o mandare a Sentry i log di un'applicazione
che nei log scrive indirizzi email — significa cambiare prima la pagina, non
dopo. Lo stesso vale per il tunnel: se un giorno il browser mandasse gli
eventi direttamente a `sentry.io`, Sentry riceverebbe l'IP del visitatore e la
frase dell'informativa diventerebbe falsa. Quei valori però non bastano per
l'IP: App Platform lo scrive in `DO-Connecting-IP`, che l'SDK non riconosce, e
fino al 20/12/2026 arrivava a Sentry. Lo toglie `App\Support\FiltroDiSentry`.

**I caratteri tipografici non sono più fra questi.** Montserrat e Playfair
Display arrivavano da `fonts.googleapis.com` su ogni pagina pubblica: l'IP del
visitatore raggiungeva Google prima di qualsiasi scelta, per una cosa che
possiamo servire noi. Ora stanno in `public/fonts`, i `@font-face` in
`resources/css/app.css`, e la CSP non ha più bisogno degli host di Google.

**reCAPTCHA non c'è** (analisi di conformità del 20/10/2026). Chi trova
`_grecaptcha`, `_form_1_` o `acf` nel `localStorage` vede i residui del
vecchio WordPress, che sullo stesso indirizzo incorporava il modulo
ActiveCampaign (`activehosted.com/f/embed.php?id=1`) e il reCAPTCHA di
Contact Form 7. Il sito nuovo non lo carica da nessuna parte: né nel codice,
né nei contenuti del database, né nel pannello o nel suo login (verificato con
un browser pulito). I moduli pubblici si difendono con honeypot e `throttle`.
`resources/js/Support/residuiDelVecchioSito.js` toglie quelle chiavi al primo
caricamento, e `scripts/verifica-preconsenso.mjs` (ogni lunedì, in
`scansione-cookie.yml`) fallisce se una richiesta a `google.com/recaptcha` o
`gstatic.com` parte prima del consenso.

**CompreFace non è una terza parte**: gira su un droplet della società, a
Francoforte, raggiungibile solo dalla VPC (`COMPREFACE_HOST`). Le fotografie non
escono verso servizi di riconoscimento esterni.

---

## 4. Riconoscimento dei volti, in breve

Quello che l'informativa dice, e dove sta:

- ogni foto dell'archivio passa da `AnalyzeGalleryImageJob`: prima il servizio
  di **rilevamento** di CompreFace (`/detection/detect`, solo riquadri, nessuna
  impronta) trova i volti; quelli alti meno del 4% del lato corto della foto
  (`quota_volto_riconoscimento`, il pubblico sullo sfondo) si **coprono**
  (`App\Support\VoltiDiSfondo`) e solo dopo la foto va a `/recognize`. Se
  restano solo volti di sfondo il riconoscimento non parte. Dal 5/10/2026,
  dopo il parere tecnico di quel giorno; le foto analizzate prima hanno
  confrontato tutti i volti;
- i volti in primo piano di persone non registrate (avversarie, arbitri,
  ospiti) si confrontano ancora, e l'informativa lo dice;
- anche la misura del volto di un esempio di addestramento passa dal
  rilevamento, non dal riconoscimento: non confronta nessuno;
- **si conservano solo le impronte dei soggetti registrati** dalla redazione
  (`addFaceExample`, atlete e staff). Il confronto degli altri volti avviene in
  memoria e non lascia niente: nessun profilo del pubblico;
- i nomi riconosciuti finiscono sul pivot `gallery_image_person`, nel filtro per
  persona dell'archivio e **nel titolo e nella descrizione dell'immagine**
  (`optimizeForSeo`), che è ciò che indicizzano i motori di ricerca — è la parte
  che rende il nome trovabile da fuori, e il motivo per cui l'informativa la
  dice;
- il job **non toglie mai un tag** (`updateOrInsert`): per disfare
  un'attribuzione sbagliata si cancellano le righe con `confidence_score` non
  nullo e si azzera `ai_analyzed_at` (vedi `CLAUDE.md` §12-ter);
- niente decisione automatizzata ai sensi dell'art. 22: l'associazione è una
  proposta che la redazione può togliere;
- la **base giuridica dichiarata è il consenso esplicito** dell'interessato
  (art. 9 §2 lett. a), raccolto dalla società fuori dal sito. Alla revoca vanno
  cancellati il soggetto su CompreFace (`deleteAllSubjectExamples`) e le righe
  di `gallery_image_person` con `confidence_score` non nullo: le fotografie
  restano, il nome no.

Chiede di comparire o di sparire: `privacy@savinodelbenevolley.it`, come tutti
gli altri diritti.

---

## 5. Punti aperti

Tre, e nessuno si chiude scrivendo codice da soli. Il quarto — i ventiquattro
mesi dei messaggi che nessun comando applicava — è chiuso: `messaggi:pota` gira
ogni settimana. Accordi con i fornitori (art. 28) e base dei trasferimenti
extra-UE (artt. 45-46): chiusi dalla società il 26/09/2026, stanno fuori dal
codice; l'informativa li dichiara.

1. **Il consenso al riconoscimento dei volti va raccolto davvero, e nessuno lo
   verifica.** L'informativa dichiara la base giuridica — consenso esplicito,
   art. 9 §2 lett. a — ma il pannello lascia addestrare **qualunque** atleta in
   rosa, comprese le U15 e le U17, e nessun campo dice se quel consenso esista:
   `players.ai_face_examples` conta le foto imparate, non l'accordo della
   persona (e su `staff_members` la colonna non c'è proprio). Finché la raccolta
   vive su carta, la promessa la mantiene chi usa il pannello.
   Se un giorno la si vuole rendere verificabile: una data
   `consenso_biometrico_il` sui due modelli, e l'azione di addestramento
   disabilitata finché è vuota.
2. ~~**Mappa e video si caricano prima del consenso.**~~ Risolto il 26/09/2026
   con il *click-to-load*: `resources/js/Components/ContenutoIncorporato.vue`
   (usato da `Palazzetto.vue`, `LiveStreamModal.vue`, `PageMediaTail.vue`,
   `ContentPage.vue`) mette un segnaposto al posto dell'iframe finché non c'è
   il consenso di marketing (`consenso.js`) o un clic su quel contenuto, con il
   link per aprirlo sulla piattaforma. YouTube si incorpora da
   `youtube-nocookie.com` e l'avvio automatico si aggiunge solo al clic.
   Informative aggiornate con la migrazione
   `2026_09_26_210000_l_informativa_dice_che_mappa_e_video_aspettano_il_consenso`,
   `ConsensoCookie::VERSIONE` alzata a `2026-09-26`. Se la scansione
   settimanale trova di nuovo cookie di terze parti prima della scelta, è un
   iframe nuovo che non passa dal componente.

3. **Il Codice di condotta manda i diritti a un'altra casella.** Ragione
   sociale e casella del sito sono risolte (§1): tutte le informative del sito,
   comprese dal 26/09/2026 quella promozionale e quella fornitori (ora pagine),
   mandano a `privacy@savinodelbenevolley.it` — l'indirizzo extra-SEE
   `privacy@savinodelbene.com` del vecchio PDF promozionale non è più
   pubblicato. Resta il Codice di condotta, che indica
   `privacy@pallavoloscandiccissd.it` e il titolare «PALLAVOLO SCANDICCI VOLLEY
   SRL»: è l'indirizzo a cui un interessato scrive per esercitare i propri
   diritti, quindi o risponde, o il documento va corretto da chi l'ha scritto.
   Da qui non si tocca.

---

## 6. Quando si aggiunge un trattamento

Quattro cose, nell'ordine:

1. il dato nuovo va nella tabella del §2 di questo file, con la sua
   conservazione e **il comando che la applica** (se non c'è, scriverlo);
2. l'elenco "quali dati raccogliamo" dell'informativa va aggiornato, con la base
   giuridica;
3. se entra un fornitore, va nei destinatari e — se è extra-UE — nella sezione
   dei trasferimenti;
4. se cambia quello che si dichiara al visitatore sui cookie, si pubblica una
   revisione della Cookie Policy con la sua `versione` nuova e il banner torna
   a chiedere.

Un cookie nuovo si spiega in `database/data/catalogo_cookie.json`, non
nell'editor del pannello: finché non è lì, la dichiarazione lo pubblica come
"non ancora classificato", ed è voluto.
