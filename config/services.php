<?php

use App\Support\SentryDsn;

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    // Progetto Sentry degli errori JavaScript, separato da quello del server
    // (App\Support\SentryDsn::perIlBrowser). Vuoto: stesso DSN del server.
    'sentry' => [
        'browser_dsn' => SentryDsn::sanitize(env('SENTRY_BROWSER_DSN')),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
        // Segreto `whsec_…` del webhook delle email non consegnate
        // (ResendWebhookController). Vuoto, ogni notifica viene rifiutata.
        'webhook_secret' => env('RESEND_WEBHOOK_SECRET'),
    ],

    // Chi riceve per email gli avvisi tecnici (App\Services\AvvisoTecnico):
    // indirizzi separati da virgola. Non sono i Super Admin — in produzione lo
    // è tutta la redazione, che non deve ricevere "coda ferma" alle tre di
    // notte. Vuoto, gli avvisi restano nella campanella del pannello.
    'avvisi' => [
        'email' => env('AVVISI_EMAIL'),
    ],

    // Lo stato dei backup (StatoDeiBackupController): i workflow lo aggiornano
    // con il token del secret `STATO_BACKUP_TOKEN`; qui ne sta solo lo sha256
    // in esadecimale, che non è un segreto. Vuoto, ogni aggiornamento è
    // rifiutato e lo stato resta rosso per dati mancanti.
    'stato_backup' => [
        'token_sha256' => env('STATO_BACKUP_TOKEN_SHA256'),
    ],

    // Il sale dell'impronta dell'IP nel registro dei consensi ai cookie
    // (ConsensoCookie::improntaDi). Segreto suo e non `APP_KEY`: la chiave
    // dell'applicazione è stata esposta e va ruotata, e ruotarla non deve
    // cambiare le impronte del registro. Si imposta una volta e non si cambia
    // più: con un sale nuovo due consensi dallo stesso indirizzo non si
    // riconoscono. Vuoto, si ripiega su `APP_KEY` per non rompere il deploy.
    'consensi' => [
        'sale' => env('CONSENSI_SALE'),
    ],

    // Chrome senza interfaccia per i PDF taggati (PdfConChrome). Vuoto: si
    // cerca nei percorsi soliti; assente, i PDF li fa dompdf, senza tag.
    'chrome' => [
        'path' => env('CHROME_PATH'),
        'abilitato' => (bool) env('PDF_CON_CHROME', true),
        // Necessario dove la sandbox di Chrome non parte (runner di CI su
        // Ubuntu 24.04). Da root si toglie comunque.
        'senza_sandbox' => (bool) env('CHROME_SENZA_SANDBOX', false),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'preview' => [
        // L'anteprima si chiude solo se lo si chiede: vedi PreviewBasicAuth.
        'enabled' => env('PREVIEW_AUTH_ENABLED', false),
        'user' => env('PREVIEW_AUTH_USER'),
        'pass' => env('PREVIEW_AUTH_PASS'),
    ],

    // Contatto per chi segnala una vulnerabilità (/.well-known/security.txt).
    'security_txt' => [
        'contatto' => env('SECURITY_TXT_CONTACT', 'allarmi@mv-consulting.it'),
    ],

    'compreface' => [
        'host' => env('COMPREFACE_HOST', 'http://localhost:8000'),
        'key' => env('COMPREFACE_KEY'),
        // Altezza minima in pixel del volto in una foto di addestramento: sotto,
        // l'impronta somiglia a chiunque e produce tag falsi al 99% (vedi
        // FacialRecognitionService::motivoDiScartoComeEsempio).
        'min_face_px' => (int) env('COMPREFACE_MIN_FACE_PX', 90),
        // CompreFace rifiuta i file oltre questo peso (MAX_FILE_SIZE=5MB sul
        // droplet): sopra, gli si manda una copia ridotta, mai l'originale.
        'max_file_bytes' => (int) env('COMPREFACE_MAX_FILE_BYTES', 5 * 1024 * 1024),
        // Una foto va "rivista" solo se un volto somiglia a una persona in
        // anagrafica almeno così tanto (senza arrivare alla soglia del tag,
        // 0.985) ed è alto almeno così tanti pixel: il resto è tribuna,
        // avversarie e arbitri, che nessuno deve rivedere. A 0.90 il flag
        // prendeva quasi metà delle foto (16/09/2026: 541 su 1.150), perché
        // due volti qualunque si somigliano spesso al 91-96%; a 0.97 circa
        // una su sei.
        'review_similarity' => (float) env('COMPREFACE_REVIEW_SIMILARITY', 0.97),
        'review_min_face_px' => (int) env('COMPREFACE_REVIEW_MIN_FACE_PX', 80),
        // Chiave del servizio di rilevamento (solo riquadri, nessuna
        // impronta): serve a trovare i volti di sfondo e coprirli prima del
        // riconoscimento. Senza, il riconoscimento non parte.
        'detection_key' => env('COMPREFACE_DETECTION_KEY'),
        // Un volto alto meno di questa quota del lato corto della foto non
        // si confronta con nessuno (VoltiDiSfondo): e' cio' che dice
        // l'informativa. Proporzione e non pixel, perche' sulle foto da 24 MP
        // anche il pubblico sfocato supera i 100 px. 0.04 = 160 px su 4000.
        'quota_volto_riconoscimento' => (float) env('COMPREFACE_RECOGNITION_MIN_FACE_RATIO', 0.04),
    ],

    'activecampaign' => [
        'url' => env('ACTIVECAMPAIGN_URL'),
        'key' => env('ACTIVECAMPAIGN_API_KEY'),
        'list_id' => env('ACTIVECAMPAIGN_LIST_ID'),
        // Il tag che le automazioni «Double opt-in» e «Welcome Series»
        // leggono come conferma gia' avvenuta (SyncNewsletterToActiveCampaign).
        'tag_confermato' => env('ACTIVECAMPAIGN_TAG_CONFERMATO', 'Confermato opt-in'),
    ],

    'stripe' => [
        'key' => env('STRIPE_KEY'),
        'secret' => env('STRIPE_SECRET'),
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
    ],

    'paypal' => [
        'client_id' => env('PAYPAL_CLIENT_ID'),
        'client_secret' => env('PAYPAL_CLIENT_SECRET'),
        'mode' => env('PAYPAL_MODE', 'sandbox'), // 'sandbox' or 'live'
        'webhook_id' => env('PAYPAL_WEBHOOK_ID'),
    ],

    /*
    |--------------------------------------------------------------------------
    | WooCommerce (migrazione una tantum del vecchio shop)
    |--------------------------------------------------------------------------
    |
    | Il comando di migrazione leggeva queste variabili con env(): con la config
    | in cache, come in produzione, env() restituisce null e il comando partiva
    | con credenziali vuote.
    |
    */

    'woocommerce' => [
        'url' => env('WOOCOMMERCE_URL'),
        'consumer_key' => env('WOOCOMMERCE_CONSUMER_KEY'),
        'consumer_secret' => env('WOOCOMMERCE_CONSUMER_SECRET'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Lega Volley Femminile
    |--------------------------------------------------------------------------
    |
    | Calendario, risultati e classifica arrivano dal sito ufficiale della Lega,
    | che non espone API: le pagine pubbliche vengono scaricate e parsate.
    | `club_id` è l'identificativo del Savino Del Bene nell'anagrafica della
    | Lega e serve ad agganciare i dati remoti alla squadra già presente in
    | archivio invece di crearne un duplicato.
    |
    */

    /*
    |--------------------------------------------------------------------------
    | Wikipedia
    |--------------------------------------------------------------------------
    |
    | Sorgente del palmarès delle atlete. Si leggono le API MediaWiki pubbliche
    | (nessuna chiave), quindi qui c'è solo l'etichetta con cui ci si presenta:
    | le regole d'uso chiedono uno user agent che identifichi l'applicazione e
    | un contatto raggiungibile.
    |
    */

    'wikipedia' => [
        'lang' => env('WIKIPEDIA_LANG', 'it'),
        'timeout' => (int) env('WIKIPEDIA_TIMEOUT', 15),
        'user_agent' => env(
            'WIKIPEDIA_USER_AGENT',
            'SavinoDelBeneVolleyBot/1.0 (https://www.savinodelbenevolley.it; marketing@savinodelbenevolley.it)'
        ),
    ],

    // CEV Champions League: calendario, risultati e classifica del girone dal
    // vecchio portale competizioni della CEV, che pubblica pagine HTML
    // statiche (il sito nuovo, championsleague.cev.eu, le carica via
    // JavaScript). L'identificativo della competizione cambia a ogni edizione:
    // 1948 = Champions League femminile 2026/2027, 1802 = 2025/2026.
    'cev' => [
        'base_url' => env('CEV_BASE_URL', 'https://www-old.cev.eu/Competition-Area'),
        'competition_id' => (int) env('CEV_COMPETITION_ID', 1948),
        // Anno di apertura della stagione a cui appartiene la competizione,
        // come per la Lega: 2026 = stagione 2026/2027.
        'season_year' => (int) env('CEV_SEASON_YEAR', 2026),
        // Come la CEV scrive il nome della nostra squadra. L'identificativo
        // della squadra sul portale cambia a ogni edizione, il nome no.
        'nomi_della_societa' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('CEV_NOMI_DELLA_SOCIETA', 'Savino Del Bene SCANDICCI'))
        ))),
        // Il portale scrive l'ora locale del palazzetto: per convertirla serve
        // il fuso della citta', riconosciuta dalla fine del nome dell'impianto
        // ("Vakifbank Spor Sarayi ISTANBUL"). Le citta' che non compaiono qui
        // valgono Europe/Rome, che copre tutta l'Europa centrale.
        'fusi_orari' => [
            'Europe/Istanbul' => ['ISTANBUL', 'ANKARA', 'IZMIR', 'BURSA', 'ANTALYA', 'KONYA', 'AYDIN', 'MERSIN', 'KAYSERI'],
            'Asia/Baku' => ['BAKU', 'TOVUZ'],
            'Europe/Bucharest' => ['BUCHAREST', 'BUCURESTI', 'VOLUNTARI', 'CLUJ', 'CLUJ-NAPOCA', 'CRAIOVA', 'TARGU MURES', 'ALBA IULIA'],
            'Europe/Sofia' => ['SOFIA', 'PLOVDIV', 'VARNA', 'BURGAS'],
            'Europe/Athens' => ['ATHENS', 'PIRAEUS', 'THESSALONIKI'],
            'Europe/Helsinki' => ['HELSINKI', 'ESPOO', 'VANTAA', 'SALO'],
            'Europe/Kyiv' => ['KYIV', 'KHARKIV', 'DNIPRO'],
            'Europe/Lisbon' => ['PORTO', 'LISBON', 'LISBOA', 'ESPINHO', 'VIANA DO CASTELO'],
            'Europe/London' => ['LONDON'],
            'Asia/Nicosia' => ['NICOSIA', 'LIMASSOL'],
            'Asia/Jerusalem' => ['TEL AVIV', 'HAIFA'],
            'Europe/Riga' => ['RIGA'],
            'Europe/Tallinn' => ['TALLINN', 'TARTU'],
            'Europe/Vilnius' => ['VILNIUS', 'KAUNAS'],
        ],
        'timeout' => (int) env('CEV_TIMEOUT', 30),
        // Giri consecutivi (uno l'ora) col portale irraggiungibile prima di
        // avvisare, e ogni quanti giri ripetere l'avviso finché dura. Dal
        // 20/12/2026 il portale cade a tratti di 3-8 ore e poi torna da solo:
        // con 3 giri partivano due o tre errori al giorno su Sentry (#298).
        'failure_alert_threshold' => (int) env('CEV_FAILURE_ALERT_THRESHOLD', 12),
        'failure_alert_repeat_every' => (int) env('CEV_FAILURE_ALERT_REPEAT_EVERY', 24),
        'user_agent' => env(
            'CEV_USER_AGENT',
            'SavinoDelBeneVolleyBot/1.0 (+https://www.savinodelbenevolley.it; calendario CEV)'
        ),
        // Una richiesta ogni quanto, in millisecondi: il portale e' vecchio e
        // lento, e un giro completo sono sei pagine.
        'pausa_ms' => (int) env('CEV_PAUSA_MS', 1500),
    ],

    'lvf' => [
        'base_url' => env('LVF_BASE_URL', 'https://www.legavolleyfemminile.it'),
        // I tabellini vivono su un host separato: è la pagina che il Match
        // Center carica dentro un iframe.
        'stats_base_url' => env('LVF_STATS_BASE_URL', 'https://ww5.legavolleyfemminile.it'),
        // La Lega rinumera gli identificativi di club a ogni stagione: qui vanno
        // elencati tutti quelli noti del Savino Del Bene, altrimenti importando
        // una stagione passata la squadra verrebbe duplicata.
        // 710955 = 2026/2027, 710918 = 2025/2026.
        'club_ids' => array_values(array_filter(array_map(
            'intval',
            explode(',', (string) env('LVF_CLUB_IDS', '710955,710918'))
        ))),
        // Le pagine pubbliche della Lega elencano tutte le divisioni insieme.
        // Qui si dichiara quale campionato appartiene alla società: le gare
        // delle altre divisioni non vengono importate.
        'divisions' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('LVF_DIVISIONS', 'a1'))
        ))),
        'excluded_divisions' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('LVF_EXCLUDED_DIVISIONS', 'a2,a3,b1,b2'))
        ))),
        'timeout' => env('LVF_TIMEOUT', 30),
        // Il comando gira ogni ora e il sito della Lega ha cali temporanei: si
        // avvisa dopo tre giri a vuoto di fila (circa tre ore di buco), non al
        // primo errore, altrimenti l'avviso diventa rumore da ignorare.
        'failure_alert_threshold' => (int) env('LVF_FAILURE_ALERT_THRESHOLD', 3),
        // Finché il guasto dura il comando continua a fallire: dopo il primo
        // avviso si ripete una volta al giorno (24 fallimenti orari).
        'failure_alert_repeat_every' => (int) env('LVF_FAILURE_ALERT_REPEAT_EVERY', 24),
        'user_agent' => env(
            'LVF_USER_AGENT',
            'SavinoDelBeneVolleyBot/1.0 (+https://www.savinodelbenevolley.it; sincronizzazione calendario)'
        ),
    ],

    /*
    |--------------------------------------------------------------------------
    | Google Analytics 4 — Data API
    |--------------------------------------------------------------------------
    |
    | Le statistiche del sito si leggono con un service account, non con OAuth
    | per utente: la property GA4 aggiunge l'email del service account come
    | Visualizzatore e basta. Niente schermata di consenso Google da far
    | verificare, niente token da rinnovare.
    |
    | Il JSON del service account NON sta nel repository (che è pubblico): o un
    | file fuori dal repo, o la variabile con il JSON (anche base64) iniettata
    | come secret da DigitalOcean App Platform.
    |
    */

    'ga4' => [
        'service_account_file' => env('GA4_SERVICE_ACCOUNT_FILE'),
        'service_account_json' => env('GA4_SERVICE_ACCOUNT_JSON'),
        'timeout' => (int) env('GA4_TIMEOUT', 30),
        // Fuso in cui GA4 chiude la giornata per le nostre property. Le date
        // relative ("28daysAgo", "today") sono risolte da Google in questo fuso:
        // le chiavi della serie giornaliera devono essere calcolate uguale,
        // altrimenti l'ultimo giorno risulta sempre vuoto.
        'timezone' => env('GA4_TIMEZONE', 'Europe/Rome'),
    ],

    /*
    | Google Ads: ID dell'account (AW-…) e etichetta della conversione
    | d'acquisto. Vuoti per impostazione: con l'ID il tag si carica solo con il
    | consenso di marketing (analytics.js) e la CSP apre gli host di Ads.
    */
    'google_ads' => [
        'id' => env('GOOGLE_ADS_ID'),
        'purchase_label' => env('GOOGLE_ADS_PURCHASE_LABEL'),
    ],

    /*
    | Traduzione automatica delle notizie in inglese (Google Cloud Translation).
    | Usa il service account di GA4: stesso progetto Google («Savino Analytics»),
    | con il ruolo «Utente API Cloud Translation». Niente chiavi in più.
    | Quota gratuita: 500.000 caratteri al mese; budget con avviso a 5 €.
    */
    /*
    | YouTube Data API v3: se una diretta è bloccata in alcuni paesi, prima di
    | aprirla da sola in home. Stesso service account di GA4; nel progetto
    | Google va abilitata la «YouTube Data API v3».
    */
    'youtube' => [
        'timeout' => (int) env('YOUTUBE_TIMEOUT', 5),
    ],

    'google_translate' => [
        'attiva' => (bool) env('TRADUZIONE_AUTOMATICA', true),
        // Minuti di attesa dopo l'ultimo salvataggio: la redazione corregge
        // ancora, e ogni traduzione consuma caratteri della quota.
        'ritardo_minuti' => (int) env('TRADUZIONE_AUTOMATICA_RITARDO', 30),
        'timeout' => (int) env('GOOGLE_TRANSLATE_TIMEOUT', 60),
    ],

    /*
    |--------------------------------------------------------------------------
    | Meta (Instagram + Facebook) — Graph API
    |--------------------------------------------------------------------------
    |
    | Un'unica app Meta serve tutti gli account social della società: ogni
    | account business si collega con il proprio OAuth ("Facebook Login for
    | Business") e il token finisce cifrato in `social_accounts`.
    |
    | `config_id` è l'ID della configurazione di Facebook Login for Business:
    | quando c'è sostituisce l'elenco degli scope. La configurazione deve
    | includere `read_insights`, altrimenti le metriche della Pagina arrivano
    | vuote SENZA errore.
    |
    */

    'meta' => [
        'app_id' => env('META_APP_ID'),
        'app_secret' => env('META_APP_SECRET'),
        'config_id' => env('META_CONFIG_ID'),
        // Normalmente si ricava dalla rotta di callback: la variabile serve
        // solo se il dominio pubblico non coincide con APP_URL (anteprime,
        // ambienti dietro proxy), perché Meta pretende la corrispondenza
        // esatta con l'URI dichiarato nell'app.
        'redirect_uri' => env('META_REDIRECT_URI'),
        'graph_version' => env('META_GRAPH_VERSION', 'v24.0'),
        'timeout' => (int) env('META_TIMEOUT', 30),
        // Meta consolida gli insight con un paio di giorni di ritardo: prima di
        // allora un giorno già scaricato può ancora cambiare.
        'data_delay_days' => (int) env('META_DATA_DELAY_DAYS', 2),
        // Fuso in cui Meta chiude la giornata per gli account italiani.
        'timezone' => env('META_TIMEZONE', 'Europe/Rome'),

        // Il Pixel misura il funnel pubblicitario sul sito, cosa diversa dagli
        // insight letti via Graph API: l'ID sta nelle impostazioni del pannello
        // perché non è un segreto (il browser lo espone comunque) e cambia
        // senza bisogno di un rilascio.
        //
        // Il pixel sta sotto il consenso di marketing del banner: finché il
        // visitatore non lo dà, non si carica. Prima il valore di partenza era
        // `false` — il toggle "marketing" del banner era quindi una casella che
        // non governava niente. La variabile resta per poterlo riaprire in
        // fretta, ma il posto giusto per decidere è il banner.
        'pixel_requires_consent' => filter_var(env('META_PIXEL_REQUIRES_CONSENT', true), FILTER_VALIDATE_BOOL),

        // Conversions API: l'acquisto mandato anche dal server
        // (App\Jobs\InviaAcquistoAMeta), solo per gli ordini fatti con il
        // consenso di marketing. Spenta finche' privacy e cookie policy non lo
        // dichiarano. Il token si genera in Events Manager → Impostazioni del
        // pixel; il codice di prova (Test Events) tiene gli eventi fuori dalle
        // statistiche.
        'capi' => [
            'enabled' => filter_var(env('META_CAPI_ENABLED', false), FILTER_VALIDATE_BOOL),
            'token' => env('META_CAPI_TOKEN'),
            'test_event_code' => env('META_CAPI_TEST_EVENT_CODE'),
        ],
    ],

];
