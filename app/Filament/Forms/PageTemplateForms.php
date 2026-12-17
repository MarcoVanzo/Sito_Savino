<?php

namespace App\Filament\Forms;

use App\Enums\AffiliateTier;
use App\Filament\Forms\Templates\ComunicazioneTemplateForm;
use App\Filament\Forms\Templates\TicketingTemplateForm;
use App\Filament\Forms\Templates\YouthTemplateForm;
use App\Support\DocumentiLegali;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;

class PageTemplateForms
{
    /**
     * Stati di un turno del Summer Camp: il valore salvato è il testo mostrato.
     *
     * @var array<string, string>
     */
    private const STATI_DEI_TURNI = [
        'Iscrizioni Aperte' => 'Iscrizioni Aperte',
        'Ultimi Posti' => 'Ultimi Posti',
        'Sold Out' => 'Sold Out',
        'In Arrivo' => 'In Arrivo',
    ];

    /**
     * Coda multimediale di una pagina: un video e una galleria, dopo il testo.
     *
     * Le pagine dei progetti sociali raccontavano solo a parole quello che di
     * suo e' fatto di campo e di persone. Il video accetta gli stessi indirizzi
     * della diretta delle gare (App\Support\LiveStream): YouTube, Vimeo, Twitch
     * e Dailymotion, e nessun altro dominio.
     *
     * @return array<int, Component>
     */
    private static function mediaTailSchema(): array
    {
        return [
            TextInput::make('content_data.video_url')
                ->label('Video (YouTube, Vimeo, Twitch o Dailymotion)')
                ->url()
                ->helperText('Incolla il link del video. Compare in fondo alla pagina, dopo il testo.')
                ->placeholder('es. https://www.youtube.com/watch?v=...')
                ->columnSpanFull(),
            SpatieMediaLibraryFileUpload::make('gallery')
                ->label('Galleria fotografica')
                ->helperText('Le foto compaiono in fondo alla pagina. Si riordinano trascinandole.')
                ->collection('gallery')
                ->multiple()
                ->reorderable()
                ->appendFiles()
                ->image()
                ->maxSize(4096)
                ->columnSpanFull(),
        ];
    }

    /**
     * Elenco di documenti scaricabili (PDF) di una pagina.
     *
     * Serve al bilancio di sostenibilita', che ha un'edizione per stagione, ma
     * vale per qualunque pagina di contenuto che debba allegare dei documenti.
     */
    private static function documentsRepeater(string $label): Repeater
    {
        return Repeater::make('content_data.documents')
            ->label($label)
            ->schema([
                TextInput::make('title')
                    ->label('Titolo')
                    ->required()
                    ->placeholder('es. Bilancio di Sostenibilita\' 2024/2025'),
                Textarea::make('description')
                    ->label(EtichetteDeiCampi::SHORT_DESCRIPTION)
                    ->rows(2),
                FileUpload::make('file')
                    ->label('File PDF')
                    ->acceptedFileTypes([EtichetteDeiCampi::PDF_MIME])
                    ->directory('documenti')
                    ->required()
                    ->preserveFilenames()
                    ->columnSpanFull(),
            ])
            ->columns(2)
            ->columnSpanFull()
            ->defaultItems(0)
            ->createItemButtonLabel('Aggiungi documento')
            ->collapsible();
    }

    /**
     * Campi delle pagine di contenuto semplice (template "Pagina Contenuto"):
     * pulsante di richiamo e galleria fotografica, entrambi opzionali.
     *
     * La galleria usa la media library e non un upload su disco, così le
     * immagini finiscono dove finiscono tutte le altre (Spaces in produzione)
     * e gli URL restano validi anche fuori dal server web.
     */
    public static function getContentPageSchema(): array
    {
        return [
            Fieldset::make('Pulsante')
                ->schema([
                    TextInput::make('content_data.button_text')
                        ->label(EtichetteDeiCampi::BUTTON_TEXT)
                        ->placeholder('es. Scrivici'),
                    TextInput::make('content_data.button_url')
                        ->label('Destinazione')
                        ->helperText('Indirizzo web oppure mailto:indirizzo@dominio.it')
                        ->placeholder('es. mailto:marketing@savinodelbenevolley.it'),
                ])
                ->columns(2),
            self::documentsRepeater('Documenti scaricabili'),
            ...self::mediaTailSchema(),
        ];
    }

    /**
     * Campi del template "Talent Day".
     *
     * La pagina prendeva in prestito il modello del Summer Camp e mostrava i
     * contenuti di quello: le tappe di selezione, i turni per anno di nascita e
     * il modulo d'iscrizione non avevano dove stare.
     *
     * @return array<int, Component>
     */
    public static function getTalentDaySchema(): array
    {
        return [
            Fieldset::make('Intestazione')
                ->schema([
                    TextInput::make('content_data.hero_label')
                        ->label('Etichetta sopra il titolo')
                        ->placeholder('es. Talent Scouting'),
                    TextInput::make('content_data.hero_subtitle')
                        ->label('Sottotitolo')
                        ->placeholder('es. Insegui il Tuo Sogno'),
                ])
                ->columns(2),

            TextInput::make('content_data.stages_title')
                ->label('Titolo della sezione tappe')
                ->placeholder('es. Le Tappe'),
            Repeater::make('content_data.stages')
                ->label('Tappe')
                ->schema([
                    TextInput::make('date')
                        ->label('Data')
                        ->required()
                        ->placeholder('es. 19 Maggio'),
                    TextInput::make('place')
                        ->label('Sede')
                        ->placeholder('es. Palasport, via Rialdoli, Scandicci (FI)'),
                    TextInput::make('status')
                        ->label('Stato')
                        ->placeholder('es. Disponibile oppure Sold out'),
                    Toggle::make('sold_out')
                        ->label('Esaurita')
                        ->helperText('Spegne l\'evidenza colorata sullo stato. Quando tutte le tappe sono esaurite o concluse, il pulsante del modulo di iscrizione sparisce da solo.'),
                ])
                ->columns(2)
                ->columnSpanFull()
                ->defaultItems(0)
                ->createItemButtonLabel('Aggiungi tappa')
                ->collapsible()
                ->itemLabel(fn (array $state): ?string => trim(($state['date'] ?? '').' — '.($state['place'] ?? '')) ?: null),

            TextInput::make('content_data.slots_title')
                ->label('Titolo della sezione turni')
                ->placeholder('es. Orari e Categorie'),
            Repeater::make('content_data.slots')
                ->label('Turni')
                ->schema([
                    TextInput::make('time')
                        ->label('Orario')
                        ->placeholder('es. 16:00-17:30'),
                    TextInput::make('years')
                        ->label('Anni di nascita')
                        ->placeholder('es. atlete nate dal 2012 al 2014'),
                ])
                ->columns(2)
                ->columnSpanFull()
                ->defaultItems(0)
                ->createItemButtonLabel('Aggiungi turno'),

            Fieldset::make('Iscrizione')
                ->schema([
                    TextInput::make('content_data.signup_title')
                        ->label('Titolo'),
                    Textarea::make('content_data.signup_description')
                        ->label('Descrizione')
                        ->rows(2),
                    TextInput::make('content_data.signup_url')
                        ->label('Link al modulo d\'iscrizione')
                        ->url()
                        ->placeholder('https://...'),
                    TextInput::make('content_data.signup_cta')
                        ->label(EtichetteDeiCampi::BUTTON_TEXT)
                        ->placeholder('es. Iscriviti'),
                    TextInput::make('content_data.signup_email')
                        ->label('Email per informazioni')
                        ->email()
                        ->helperText('Se vuoto vale quella in Impostazioni -> Contatti.'),
                    // `partners_note` e non `partners`: quel nome nelle
                    // Convenzioni e' l'elenco dei partner (un Repeater), e
                    // Filament idrata anche i campi delle sezioni nascoste.
                    // Con un testo sotto quella chiave il Repeater delle
                    // Convenzioni riceveva una stringa e la pagina Talent Day
                    // non si apriva piu' in redazione (500).
                    Textarea::make('content_data.partners_note')
                        ->label('Societa\' partner')
                        ->rows(2)
                        ->columnSpanFull(),
                ])
                ->columns(2),

            ...self::mediaTailSchema(),
        ];
    }

    /**
     * Restituisce i campi specifici per il template "Società"
     */
    public static function getSocietaSchema(): array
    {
        return [
            TextInput::make('content_data.hero_subheading')
                ->label(EtichetteDeiCampi::HERO_SUBTITLE)
                ->placeholder('es. Dal 1982'),
            Textarea::make('content_data.hero_description')
                ->label(EtichetteDeiCampi::HERO_DESCRIPTION)
                ->helperText('Mostrata sotto al titolo quando la pagina non ha un contenuto testuale.')
                ->rows(3),
        ];
    }

    /**
     * Biglietteria e Campagna Abbonamenti: il form sta in TicketingTemplateForm.
     *
     * @return array<int, Component>
     */
    public static function getTicketingSchema(): array
    {
        return TicketingTemplateForm::schema();
    }

    /**
     * Convenzioni per gli abbonati: i partner che offrono agevolazioni, con
     * il link al loro sito e il riassunto dello sconto. L'introduzione sta
     * nell'editor della pagina.
     *
     * @return array<int, Component>
     */
    public static function getConvenzioniSchema(): array
    {
        return [
            TextInput::make('content_data.hero_label')
                ->label(EtichetteDeiCampi::HERO_BADGE),
            Textarea::make('content_data.hero_subtitle')
                ->label(EtichetteDeiCampi::HERO_SUBTITLE),
            TextInput::make('content_data.partners_heading')
                ->label('Titolo dell\'elenco dei partner')
                ->placeholder('es. I nostri partner'),
            Textarea::make('content_data.partners_empty')
                ->label('Testo quando non ci sono partner')
                ->rows(2)
                ->placeholder('es. Le convenzioni della stagione sono in arrivo.'),
            Repeater::make('content_data.partners')
                ->label('Partner convenzionati')
                ->schema([
                    TextInput::make('name')
                        ->label('Nome del partner')
                        ->required()
                        ->placeholder('es. Trattoria da Mario'),
                    TextInput::make('url')
                        ->label('Sito o pagina dedicata')
                        ->url()
                        ->placeholder('es. https://www.partner.it/savino')
                        ->helperText('Il nome del partner rimanda qui.'),
                    TextInput::make('discount')
                        ->label('Sconto')
                        ->placeholder('es. 10%'),
                    FileUpload::make('logo')
                        ->label('Logo (facoltativo)')
                        ->image()
                        ->directory('convenzioni')
                        ->maxSize(2048),
                    Textarea::make('description')
                        ->label('Su cosa si applica')
                        ->rows(2)
                        ->placeholder('es. Sul conto a pranzo e a cena, bevande escluse')
                        ->columnSpanFull(),
                    Textarea::make('how_to_use')
                        ->label('Come usarla')
                        ->rows(2)
                        ->placeholder('es. Presentando la tessera dell\'abbonamento e un documento d\'identità')
                        ->columnSpanFull(),
                ])
                ->columns(2)
                ->columnSpanFull()
                ->defaultItems(0)
                ->reorderable()
                ->collapsible()
                ->itemLabel(fn (array $state): ?string => $state['name'] ?? null)
                ->createItemButtonLabel('Aggiungi partner'),
        ];
    }

    /**
     * Progetto Affiliazioni: le societa' del progetto, divise nei tre livelli
     * del sito precedente (Main Partner, Partner Ufficiale, Societa'
     * Affiliate).
     *
     * Un solo elenco con il livello accanto a ogni societa', non tre elenchi:
     * spostare una societa' di livello e' cambiare una tendina, e i gruppi in
     * pagina li compone il frontend nell'ordine di AffiliateTier.
     */
    public static function getAffiliazioniSchema(): array
    {
        return [
            TextInput::make('content_data.hero_label')
                ->label(EtichetteDeiCampi::HERO_BADGE)
                ->placeholder('es. Progetto Affiliazioni'),
            Textarea::make('content_data.hero_description')
                ->label(EtichetteDeiCampi::HERO_DESCRIPTION)
                ->rows(2),
            TextInput::make('content_data.clubs_heading')
                ->label('Titolo dell\'elenco')
                ->placeholder('es. Le societa\' del progetto')
                ->columnSpanFull(),
            Repeater::make('content_data.affiliates')
                ->label('Societa\' del progetto')
                ->schema([
                    TextInput::make('name')
                        ->label('Nome della societa\'')
                        ->required()
                        ->placeholder('es. Volley Appennino'),
                    Select::make('tier')
                        ->label('Livello')
                        ->options(AffiliateTier::opzioni())
                        ->default(AffiliateTier::Affiliated->value)
                        ->required(),
                    TextInput::make('url')
                        ->label('Sito della societa\'')
                        ->url()
                        ->placeholder('es. https://www.volleyappennino.it')
                        ->helperText('Il logo rimanda qui. Senza indirizzo resta un riquadro non cliccabile.'),
                    FileUpload::make('logo')
                        ->label('Logo')
                        ->image()
                        ->directory('affiliazioni')
                        ->maxSize(2048)
                        ->helperText('Su fondo bianco o trasparente. Senza logo si vede il nome.'),
                ])
                ->columns(2)
                ->columnSpanFull()
                ->defaultItems(0)
                ->reorderable()
                ->collapsible()
                ->itemLabel(fn (array $state): ?string => $state['name'] ?? null)
                ->createItemButtonLabel('Aggiungi societa\''),
        ];
    }

    /**
     * SDB Volley Club Race: regolamento nell'editor della pagina, classifica
     * delle societa' compilata a mano. L'ordine in pagina lo decide il
     * punteggio, non la posizione nell'elenco.
     */
    public static function getClubRaceSchema(): array
    {
        return [
            TextInput::make('content_data.hero_label')
                ->label(EtichetteDeiCampi::HERO_BADGE),
            Textarea::make('content_data.hero_subtitle')
                ->label(EtichetteDeiCampi::HERO_SUBTITLE)
                ->rows(2),
            Fieldset::make('Classifica')
                ->schema([
                    TextInput::make('content_data.standings_title')
                        ->label('Titolo della classifica')
                        ->placeholder('es. Classifica'),
                    TextInput::make('content_data.standings_updated')
                        ->label('Aggiornata al')
                        ->placeholder('es. 12 gennaio 2027'),
                    Repeater::make('content_data.standings')
                        ->label('Società in classifica')
                        ->schema([
                            TextInput::make('club')
                                ->label('Società')
                                ->required(),
                            TextInput::make('points')
                                ->label('Punti')
                                ->numeric()
                                ->minValue(0)
                                ->required(),
                        ])
                        ->columns(2)
                        ->columnSpanFull()
                        ->defaultItems(0)
                        ->createItemButtonLabel('Aggiungi società')
                        ->itemLabel(fn (array $state): ?string => $state['club'] ?? null)
                        ->collapsible(),
                    Textarea::make('content_data.standings_note')
                        ->label('Nota sotto la classifica')
                        ->rows(2)
                        ->columnSpanFull(),
                ])
                ->columns(2),
        ];
    }

    /**
     * Restituisce i campi specifici per il template "Società - Storia"
     */
    public static function getStoriaSchema(): array
    {
        return [
            Repeater::make('content_data.timeline')
                ->defaultItems(0)
                ->label('Tappe Fondamentali (Timeline)')
                ->schema([
                    TextInput::make('year')
                        ->label('Anno')
                        ->required()
                        ->placeholder('es. 1982'),
                    TextInput::make('title')
                        ->label('Titolo della Tappa')
                        ->required()
                        ->placeholder('es. Le Origini'),
                    Textarea::make('description')
                        ->label('Descrizione dettagliata')
                        ->required()
                        ->placeholder('Inserisci la descrizione della tappa...'),
                ])
                ->columns(1)
                ->columnSpanFull()
                ->createItemButtonLabel('Aggiungi Tappa'),
        ];
    }

    /**
     * Restituisce i campi specifici per il template "Società - Palazzetto"
     */
    public static function getPalazzettoSchema(): array
    {
        return [
            TextInput::make('content_data.venue_name')
                ->label('Nome della struttura')
                ->placeholder('es. Pala BigMat'),
            TextInput::make('content_data.venue_address')
                ->label('Indirizzo completo')
                ->placeholder('es. Via del Tridente, 5 — 50127 Firenze (FI)'),
            TextInput::make('content_data.maps_link')
                ->label('Link Google Maps (Pulsante "Apri su Maps")')
                ->placeholder('es. https://maps.app.goo.gl/...'),
            // Google dà il codice HTML intero (Condividi → Incorpora una mappa):
            // chi lo incolla così com'è non deve sapere cosa sia un `src`.
            TextInput::make('content_data.maps_iframe_src')
                ->label('Mappa Google incorporata')
                ->placeholder('es. <iframe src="https://www.google.com/maps/embed?pb=…"></iframe>')
                ->helperText('Su Google Maps cerca il palazzetto, poi Condividi → Incorpora una mappa → Copia HTML e incolla qui tutto il codice. Se lasci vuoto, la mappa si centra sull\'indirizzo qui sopra.')
                ->dehydrateStateUsing(fn (?string $state): ?string => self::srcDellaMappa($state)),
            Repeater::make('content_data.services')
                ->defaultItems(0)
                ->label('Servizi della struttura')
                ->schema([
                    TextInput::make('name')
                        ->label('Nome Servizio')
                        ->required()
                        ->placeholder('es. Capienza 3500 Posti'),
                    TextInput::make('icon')
                        ->label('Icona (SVG Path d-attribute o nome)')
                        ->placeholder('es. M17 20h5v-2...'),
                ])
                ->columns(2)
                ->columnSpanFull()
                ->createItemButtonLabel('Aggiungi Servizio'),
        ];
    }

    /**
     * L'indirizzo della mappa da quello che la redazione incolla: il codice
     * `<iframe …>` di Google oppure il solo indirizzo.
     */
    public static function srcDellaMappa(?string $valore): ?string
    {
        $valore = trim((string) $valore);

        if (preg_match('/\bsrc\s*=\s*["\']([^"\']+)["\']/i', $valore, $trovato)) {
            $valore = $trovato[1];
        }

        $valore = html_entity_decode($valore, ENT_QUOTES | ENT_HTML5);

        return $valore === '' ? null : $valore;
    }

    /**
     * Restituisce i campi specifici per il template "Società - Safeguarding"
     */
    public static function getSafeguardingSchema(): array
    {
        return [
            TextInput::make('content_data.report_title')
                ->label('Titolo Sezione Segnalazioni')
                ->placeholder('es. Segnalazioni'),
            Textarea::make('content_data.report_description')
                ->label('Descrizione Sezione Segnalazioni')
                ->placeholder('es. Per segnalare comportamenti non conformi...'),
            TextInput::make('content_data.report_email')
                ->label('Email per Segnalazioni')
                ->placeholder('es. safeguarding@savinodelbenevolley.it'),
            Repeater::make('content_data.documents')
                ->label('Documenti Ufficiali scaricabili')
                ->schema([
                    TextInput::make('title')
                        ->label('Titolo Documento')
                        ->required()
                        ->placeholder('es. Codice di Condotta a Tutela dei Minori'),
                    Textarea::make('description')
                        ->label(EtichetteDeiCampi::SHORT_DESCRIPTION)
                        ->placeholder('es. Linee guida specifiche per garantire un ambiente sportivo sicuro...'),
                    // Era un campo di testo che chiedeva l'indirizzo del file: per usarlo
                    // bisognava aver gia' caricato il PDF da qualche altra parte e
                    // conoscerne il percorso, cosa che dal pannello non si puo' fare.
                    // Non obbligatorio: i documenti del seeder hanno il segnaposto "#",
                    // che il form scarta, e un solo documento senza PDF bloccava il
                    // salvataggio di tutti gli altri. Senza file il sito non mostra
                    // il pulsante di download.
                    // I documenti di governance stanno gia' in Documenti Legali, e il
                    // footer li prende da li'. Caricarli una seconda volta qui
                    // significava due copie: sostituito il PDF da una parte, l'altra
                    // restava alla versione vecchia senza che niente lo dicesse.
                    Select::make('documento_legale')
                        ->label('PDF da Documenti Legali')
                        ->options(DocumentiLegali::ETICHETTE)
                        ->placeholder('Nessuno: carico un PDF qui')
                        ->helperText('Scegliendo un documento il link usa il file caricato in Documenti Legali.')
                        ->live(),
                    FileUpload::make('file')
                        ->label('File PDF del documento')
                        ->acceptedFileTypes([EtichetteDeiCampi::PDF_MIME])
                        ->directory('safeguarding')
                        ->helperText('Senza PDF il documento compare sul sito senza pulsante di download.')
                        ->preserveFilenames()
                        ->hidden(fn (Get $get) => filled($get('documento_legale'))),
                    TextInput::make('icon')
                        ->label('Icona SVG (Opzionale)')
                        ->placeholder('es. M12 4.354a4...'),
                ])
                ->columns(2)
                ->columnSpanFull()
                ->defaultItems(0)
                ->createItemButtonLabel('Aggiungi Documento'),
        ];
    }

    /**
     * Restituisce i campi specifici per il template "Contatti"
     */
    public static function getContattiSchema(): array
    {
        return [
            Tabs::make('ContattiPageTabs')
                ->tabs([
                    Tab::make('Testi della Pagina')
                        ->icon('heroicon-o-document-text')
                        ->schema([
                            Fieldset::make('Intestazione (Hero)')
                                ->schema([
                                    TextInput::make('content_data.hero_subtitle')
                                        ->label('Sottotitolo')
                                        ->placeholder('es. Dal 1982'),
                                    Textarea::make('content_data.hero_description')
                                        ->label('Descrizione Introduttiva')
                                        ->rows(3)
                                        ->columnSpanFull(),
                                ])->columns(2),

                            Fieldset::make('Modulo di Contatto')
                                ->schema([
                                    TextInput::make('content_data.form_subtitle')
                                        ->label('Sopratitolo del Modulo')
                                        ->placeholder('es. Scrivici direttamente'),
                                    TextInput::make('content_data.form_title')
                                        ->label('Titolo del Modulo')
                                        ->placeholder('es. Scrivici'),
                                    TextInput::make('content_data.form_success_message')
                                        ->label('Messaggio di Conferma Invio')
                                        ->placeholder('es. Messaggio inviato con successo!'),
                                ])->columns(2),

                            // Il template legge queste etichette da content_data:
                            // senza i campi qui restavano scritte online che in
                            // redazione non si trovavano da nessuna parte.
                            Fieldset::make('Etichette del modulo')
                                ->schema([
                                    TextInput::make('content_data.form_label_name')
                                        ->label('Etichetta "Nome"')
                                        ->placeholder('es. Nome e Cognome'),
                                    TextInput::make('content_data.form_placeholder_name')
                                        ->label('Testo guida "Nome"')
                                        ->placeholder('es. Mario Rossi'),
                                    TextInput::make('content_data.form_label_email')
                                        ->label('Etichetta "Email"'),
                                    TextInput::make('content_data.form_placeholder_email')
                                        ->label('Testo guida "Email"')
                                        ->placeholder('es. mario.rossi@email.it'),
                                    TextInput::make('content_data.form_label_subject')
                                        ->label('Etichetta "Oggetto"'),
                                    TextInput::make('content_data.form_label_message')
                                        ->label('Etichetta "Messaggio"'),
                                    TextInput::make('content_data.form_placeholder_message')
                                        ->label('Testo guida "Messaggio"')
                                        ->placeholder('es. Scrivi il tuo messaggio...'),
                                    TextInput::make('content_data.form_submit_label')
                                        ->label('Pulsante di invio')
                                        ->placeholder('es. Invia Messaggio'),
                                    TextInput::make('content_data.form_sending_label')
                                        ->label('Pulsante durante l\'invio')
                                        ->placeholder('es. Invio in corso...'),
                                    TextInput::make('content_data.form_reset_label')
                                        ->label('Pulsante di annullamento')
                                        ->placeholder('es. Annulla'),
                                ])->columns(2),
                        ]),

                    Tab::make('Argomenti del Modulo')
                        ->icon('heroicon-o-chat-bubble-left-right')
                        ->schema([
                            Repeater::make('content_data.form_topics')
                                ->defaultItems(0)
                                ->label('Argomenti selezionabili')
                                ->helperText('Compaiono nella tendina "Oggetto" del modulo di contatto. Il suggerimento, se compilato, appare quando il visitatore sceglie quell\'argomento.')
                                ->addActionLabel('Aggiungi argomento')
                                ->itemLabel(fn (array $state): ?string => $state['label'] ?? $state['value'] ?? null)
                                ->schema([
                                    TextInput::make('value')
                                        ->label('Argomento')
                                        ->helperText('Testo che arriva nella mail.')
                                        ->required(),
                                    TextInput::make('label')
                                        ->label('Etichetta mostrata')
                                        ->helperText('Se vuota si usa l\'argomento.'),
                                    TextInput::make('tip_title')
                                        ->label('Titolo del suggerimento'),
                                    Textarea::make('tip_text')
                                        ->label('Testo del suggerimento')
                                        ->rows(2),
                                    TextInput::make('tip_link_text')
                                        ->label('Testo del link'),
                                    TextInput::make('tip_link_url')
                                        ->label('Indirizzo del link')
                                        ->placeholder('es. /ticketing'),
                                ])
                                ->columns(2)
                                ->columnSpanFull(),
                        ]),

                    Tab::make('Recapiti e Dati Societari')
                        ->icon('heroicon-o-building-office-2')
                        ->schema([
                            Placeholder::make('recapiti_spostati')
                                ->label('Recapiti, sede e dati fiscali')
                                ->content('Si modificano in Impostazioni → Contatti: da lì valgono per tutto il sito (footer compreso). I campi che stavano qui salvavano una copia che le pagine non leggevano.'),
                        ]),

                    Tab::make('Rubrica Referenti')
                        ->icon('heroicon-o-users')
                        ->schema([
                            Fieldset::make('Elenco Dinamico Contatti')
                                ->schema([
                                    Repeater::make('content_data.contacts_list')
                                        ->label('Contatti in Rubrica')
                                        ->addActionLabel('Aggiungi Referente / Dipartimento')
                                        ->itemLabel(fn (array $state): ?string => $state['role'] ?? null)
                                        ->schema([
                                            TextInput::make('category')
                                                ->label('Categoria Raggruppamento')
                                                ->helperText('Es. SERIE A1, SDB VOLLEY YOUTH')
                                                ->required(),
                                            TextInput::make('role')
                                                ->label('Ruolo o Nome Dipartimento')
                                                ->required()
                                                ->placeholder('es. DIRETTORE GENERALE'),
                                            TextInput::make('name')
                                                ->label('Nome del Referente')
                                                ->placeholder('es. Francesco Paoletti (Opzionale)'),
                                            TextInput::make('email')
                                                ->label('Indirizzo Email')
                                                ->email()
                                                ->placeholder('es. info@... (Opzionale)'),
                                            TextInput::make('phone')
                                                ->label('Telefono')
                                                ->placeholder('es. 333 88 24 951 (Opzionale)'),
                                        ])
                                        ->columns(2)
                                        ->grid(2)
                                        ->collapsible()
                                        ->defaultItems(0)
                                        ->columnSpanFull(),
                                ])
                                ->columnSpanFull(),
                        ]),
                ])
                ->columnSpanFull(),
        ];
    }

    /**
     * Restituisce i campi per la pagina Iscrizione (Experience) del Summer Camp
     */
    public static function getCampEnrollmentSchema(): array
    {
        return [
            TextInput::make('content_data.button_text')
                ->label('Testo del Pulsante')
                ->placeholder('es. Accedi al Portale Iscrizioni')
                ->required(),
            TextInput::make('content_data.button_url')
                ->label('URL di Destinazione Esterna')
                ->placeholder('es. https://partner-organizzatore.it/iscrizioni')
                ->url()
                ->required(),
            FileUpload::make('content_data.button_image')
                ->label('Pulsante Grafico (Immagine/Banner)')
                ->helperText('Se caricata, l\'immagine verrà usata come banner grafico cliccabile al posto del pulsante testuale standard.')
                ->image()
                ->directory('camp-enrollment')
                ->preserveFilenames(),
        ];
    }

    /**
     * Restituisce lo schema per la gestione del Magazine PDF
     */
    public static function getMagazineSchema(): array
    {
        return [
            Repeater::make('content_data.magazines')
                ->defaultItems(0)
                ->label('Edizioni del Magazine (PDF)')
                ->schema([
                    TextInput::make('title')
                        ->label('Titolo Edizione')
                        ->required()
                        ->placeholder('es. Numero 1 — Ottobre 2026'),
                    TextInput::make('publish_date')
                        ->label('Data / Periodo di Pubblicazione')
                        ->placeholder('es. Ottobre 2026'),
                    FileUpload::make('file_url')
                        ->label('File PDF del Magazine')
                        ->acceptedFileTypes([EtichetteDeiCampi::PDF_MIME])
                        ->directory('magazines/pdfs')
                        ->required()
                        ->preserveFilenames(),
                    FileUpload::make('cover_image_url')
                        ->label('Immagine di Copertina')
                        ->image()
                        ->directory('magazines/covers')
                        ->preserveFilenames(),
                ])
                ->columns(2)
                ->columnSpanFull()
                ->createItemButtonLabel('Aggiungi Edizione Magazine')
                ->collapsible(),
        ];
    }

    /**
     * Restituisce lo schema per la gestione dei video di Double Face
     */
    public static function getDoubleFaceSchema(): array
    {
        return [
            Repeater::make('content_data.youtube_videos')
                ->defaultItems(0)
                ->label('Video YouTube (Double Face)')
                ->schema([
                    TextInput::make('title')
                        ->label('Titolo Video')
                        ->required()
                        ->placeholder('es. Intervista a Ekaterina Antropova'),
                    TextInput::make('youtube_url')
                        ->label('URL / Link Video YouTube')
                        ->required()
                        ->placeholder('es. https://www.youtube.com/watch?v=... o https://youtu.be/...'),
                    Textarea::make('description')
                        ->label('Descrizione (Opzionale)')
                        ->rows(2),
                ])
                ->columns(1)
                ->columnSpanFull()
                ->createItemButtonLabel('Aggiungi Video YouTube')
                ->collapsible(),
        ];
    }

    /**
     * Schema del form per il Summer Camp
     */
    public static function getSummerCampSchema(): array
    {
        return [
            Tabs::make('Summer Camp')
                ->tabs([
                    Tab::make('Informazioni Generali')
                        ->icon('heroicon-o-information-circle')
                        ->schema([
                            Fieldset::make('Intestazioni e Copertina')
                                ->schema([
                                    TextInput::make('content_data.hero_label')
                                        ->label(EtichetteDeiCampi::HERO_BADGE)
                                        ->placeholder('es. SUMMER CAMP & EXPERIENCE'),
                                    TextInput::make('content_data.hero_subtitle')
                                        ->label(EtichetteDeiCampi::HERO_SUBTITLE)
                                        ->placeholder('es. Entra nel Mondo del Volley Professionistico'),
                                    TextInput::make('content_data.camp_section_label')
                                        ->label('Etichetta Sezione Camp')
                                        ->placeholder('es. IL CAMP'),
                                    TextInput::make('content_data.camp_title')
                                        ->label('Titolo Sezione Camp')
                                        ->placeholder('es. Un\'Esperienza Unica'),
                                ]),
                            Fieldset::make('Descrizione del Camp')
                                ->schema([
                                    Textarea::make('content_data.camp_description_1')
                                        ->label('Descrizione Paragrafo 1')
                                        ->rows(3),
                                    Textarea::make('content_data.camp_description_2')
                                        ->label('Descrizione Paragrafo 2')
                                        ->rows(3),
                                ])->columns(1),
                            Fieldset::make('Badge Camp (Volley Experience)')
                                ->schema([
                                    TextInput::make('content_data.camp_badge_title')
                                        ->label('Titolo Badge')
                                        ->placeholder('es. Summer Camp 2026'),
                                    TextInput::make('content_data.camp_badge_subtitle')
                                        ->label('Sottotitolo Badge')
                                        ->placeholder('es. Scandicci & Firenze'),
                                ])->columns(2),
                        ]),

                    Tab::make('Attività')
                        ->icon('heroicon-o-sparkles')
                        ->schema([
                            TextInput::make('content_data.activities_section_label')
                                ->label('Etichetta Sezione Attività')
                                ->placeholder('es. LE NOSTRE ATTIVITÀ'),
                            TextInput::make('content_data.activities_title')
                                ->label('Titolo Sezione Attività')
                                ->placeholder('es. Non Solo Pallavolo'),
                            Repeater::make('content_data.activities')
                                ->defaultItems(0)
                                ->label('Elenco Attività')
                                ->schema([
                                    TextInput::make('title')
                                        ->label('Titolo Attività')
                                        ->required(),
                                    TextInput::make('icon')
                                        ->label('Emoji / Icona')
                                        ->placeholder('es. 🏐')
                                        ->required(),
                                    Textarea::make('description')
                                        ->label('Descrizione Attività')
                                        ->required()
                                        ->rows(2),
                                    // Prezzi delle formule ("Le nostre formule"):
                                    // testo libero, vuoto = non compare.
                                    TextInput::make('day_camp_price')
                                        ->label('Prezzo Day Camp')
                                        ->placeholder('es. € 220'),
                                    TextInput::make('full_camp_price')
                                        ->label('Prezzo Full Camp')
                                        ->placeholder('es. € 450'),
                                ])
                                ->columns(2)
                                ->columnSpanFull()
                                ->createItemButtonLabel('Aggiungi Attività')
                                ->collapsible(),
                        ]),

                    Tab::make('Date e Locations')
                        ->icon('heroicon-o-calendar')
                        ->schema([
                            TextInput::make('content_data.dates_section_label')
                                ->label('Etichetta Sezione Date')
                                ->placeholder('es. CALENDARIO'),
                            TextInput::make('content_data.dates_title')
                                ->label('Titolo Sezione Date')
                                ->placeholder('es. Date e Locations'),
                            // Una scheda per location, con la sua foto e i suoi
                            // turni: in pagina tre per riga, l'ultima riga centrata.
                            Repeater::make('content_data.locations')
                                ->defaultItems(0)
                                ->label('Locations')
                                ->schema([
                                    TextInput::make('name')
                                        ->label('Nome della location')
                                        ->placeholder('es. Lignano Sabbiadoro (UD)')
                                        ->required(),
                                    FileUpload::make('image')
                                        ->label('Fotografia')
                                        ->image()
                                        ->directory('summer-camp')
                                        ->maxSize(8192)
                                        ->helperText('Orizzontale: in pagina si vede in formato 4:3.'),
                                    Repeater::make('turni')
                                        ->label('Turni')
                                        ->defaultItems(0)
                                        ->schema([
                                            TextInput::make('dates')
                                                ->label('Date (es. 1 - 7 Agosto)')
                                                ->required(),
                                            Select::make('status')
                                                ->label('Stato (facoltativo)')
                                                ->options(self::STATI_DEI_TURNI),
                                        ])
                                        ->columns(2)
                                        ->columnSpanFull()
                                        ->createItemButtonLabel('Aggiungi turno'),
                                ])
                                ->columns(2)
                                ->columnSpanFull()
                                ->reorderable()
                                ->itemLabel(fn (array $state): ?string => $state['name'] ?? null)
                                ->createItemButtonLabel('Aggiungi location')
                                ->collapsible(),
                            Repeater::make('content_data.dates')
                                ->defaultItems(0)
                                ->label('Turni senza location (vecchio elenco)')
                                ->helperText('Compare solo finché non c\'è nessuna location.')
                                ->collapsed()
                                ->schema([
                                    TextInput::make('period')
                                        ->label('Periodo (es. Settimana 1)')
                                        ->required(),
                                    TextInput::make('dates')
                                        ->label('Date Effettive (es. 15 - 20 Giugno)')
                                        ->required(),
                                    Select::make('status')
                                        ->label('Stato Turno')
                                        ->options(self::STATI_DEI_TURNI)
                                        ->required(),
                                ])
                                ->columns(3)
                                ->columnSpanFull()
                                ->createItemButtonLabel('Aggiungi Turno')
                                ->collapsible(),
                        ]),

                    Tab::make('In Evidenza')
                        ->icon('heroicon-o-list-bullet')
                        ->schema([
                            TagsInput::make('content_data.highlights')
                                ->label('Punti di Forza (Highlights)')
                                ->placeholder('Scrivi e premi Invio per aggiungere (es. Staff Tecnico Qualificato)'),
                            Fieldset::make('Call to Action (Iscrizione)')
                                ->schema([
                                    TextInput::make('content_data.cta_text')
                                        ->label('Testo Pulsante CTA')
                                        ->placeholder('es. Iscriviti Ora'),
                                    TextInput::make('content_data.cta_url')
                                        ->label('URL Pulsante CTA (Se vuoto, usa email di contatto)')
                                        ->placeholder('es. https://...'),
                                ])->columns(1),
                            Fieldset::make('Pulsante Contattaci (accanto a Iscriviti)')
                                ->schema([
                                    TextInput::make('content_data.contact_cta_text')
                                        ->label('Testo del pulsante')
                                        ->placeholder('es. Contattaci'),
                                    TextInput::make('content_data.contact_cta_url')
                                        ->label('Email o indirizzo')
                                        ->helperText('Con un\'email il pulsante apre un riquadro con email e telefono scritti per esteso; con un indirizzo web porta lì. Senza email, telefono o indirizzo il pulsante non compare.')
                                        ->placeholder('es. summercamp@savinodelbenevolley.it'),
                                    TextInput::make('content_data.contact_cta_phone')
                                        ->label('Telefono')
                                        ->tel()
                                        ->placeholder('es. 331 666 6683'),
                                ])->columns(1),
                        ]),

                    Tab::make('Galleria')
                        ->icon('heroicon-o-photo')
                        ->schema([
                            SpatieMediaLibraryFileUpload::make('gallery')
                                ->label('Galleria fotografica')
                                ->helperText('Le foto scorrono in orizzontale in fondo alla pagina, dopo «Iscriviti». Si riordinano trascinandole.')
                                ->collection('gallery')
                                ->multiple()
                                ->reorderable()
                                ->appendFiles()
                                ->image()
                                ->maxSize(8192)
                                ->columnSpanFull(),
                        ]),
                ])
                ->columnSpanFull(),
        ];
    }

    /**
     * Schema del form per i Progetti Sociali
     */
    public static function getSocialeSchema(): array
    {
        return [
            Tabs::make('Progetti Sociali')
                ->tabs([
                    Tab::make('Informazioni Generali')
                        ->icon('heroicon-o-information-circle')
                        ->schema([
                            Fieldset::make('Intestazioni e Mission')
                                ->schema([
                                    TextInput::make('content_data.hero_badge')
                                        ->label(EtichetteDeiCampi::HERO_BADGE)
                                        ->placeholder('es. PROGETTI SOCIALI'),
                                    TextInput::make('content_data.hero_description')
                                        ->label(EtichetteDeiCampi::HERO_DESCRIPTION)
                                        ->placeholder('es. Più di uno sport: un impegno costante verso il territorio...'),
                                    TextInput::make('content_data.mission_badge')
                                        ->label('Etichetta Sezione Missione')
                                        ->placeholder('es. LA NOSTRA MISSIONE'),
                                    TextInput::make('content_data.mission_title')
                                        ->label('Titolo Missione')
                                        ->placeholder('es. I Nostri Valori in Campo'),
                                ]),
                            Fieldset::make('Titoli Sezioni')
                                ->schema([
                                    TextInput::make('content_data.initiatives_badge')
                                        ->label('Etichetta Sezione Iniziative')
                                        ->placeholder('es. COSA FACCIAMO'),
                                    TextInput::make('content_data.initiatives_title')
                                        ->label('Titolo Sezione Iniziative')
                                        ->placeholder('es. Le Nostre Iniziative'),
                                    TextInput::make('content_data.results_badge')
                                        ->label('Etichetta Sezione Impatto')
                                        ->placeholder('es. I RISULTATI'),
                                    TextInput::make('content_data.impact_title')
                                        ->label('Titolo Sezione Impatto')
                                        ->placeholder('es. Il Nostro Impatto'),
                                ]),
                            Fieldset::make('Testi della Missione')
                                ->schema([
                                    Textarea::make('content_data.mission_text_1')
                                        ->label('Testo Paragrafo 1')
                                        ->rows(3),
                                    Textarea::make('content_data.mission_text_2')
                                        ->label('Testo Paragrafo 2')
                                        ->rows(3),
                                ])->columns(1),
                        ]),

                    Tab::make('Progetti')
                        ->icon('heroicon-o-folder-open')
                        ->schema([
                            Repeater::make('content_data.projects')
                                ->defaultItems(0)
                                ->label('Elenco Progetti')
                                ->schema([
                                    TextInput::make('title')
                                        ->label('Titolo Progetto')
                                        ->required(),
                                    TextInput::make('tag')
                                        ->label('Tag / Categoria')
                                        ->placeholder('es. INCLUSIONE'),
                                    TextInput::make('icon')
                                        ->label('Emoji / Icona')
                                        ->placeholder('es. 🏐'),
                                    Select::make('color')
                                        ->label('Colore Tema')
                                        ->options([
                                            'savino-blue' => 'Blu Savino',
                                            'savino-red' => 'Rosso Savino',
                                            'savino-pink' => 'Rosa Savino',
                                            'savino-fucsia' => 'Fucsia Savino',
                                        ])
                                        ->required(),
                                    Textarea::make('description')
                                        ->label('Descrizione Progetto')
                                        ->rows(3)
                                        ->columnSpanFull(),
                                    // Due modi di chiudere la scheda, non due
                                    // pulsanti: con l'indirizzo di posta il
                                    // progetto mostra "Contattaci", altrimenti
                                    // "Scopri" verso la pagina. L'email vince,
                                    // perche' i progetti che si raccontano in
                                    // una pagina non hanno un referente a cui
                                    // scrivere.
                                    TextInput::make('contact_email')
                                        ->label('Email di contatto (pulsante "Contattaci")')
                                        ->email()
                                        ->placeholder('es. federico.latanza@savinodelbenevolley.it')
                                        ->helperText('Con email o telefono la scheda mostra "Contattaci" (apre un riquadro con i recapiti) al posto di "Scopri".')
                                        ->columnSpanFull(),
                                    TextInput::make('contact_phone')
                                        ->label('Telefono di contatto (pulsante "Contattaci")')
                                        ->tel()
                                        ->placeholder('es. 331 666 6683')
                                        ->columnSpanFull(),
                                    TextInput::make('link')
                                        ->label('Link "Scopri" (opzionale)')
                                        ->placeholder('es. /sociale/volley-4-all oppure https://...')
                                        ->helperText('Usato solo se non ci sono email né telefono.')
                                        ->columnSpanFull(),
                                ])
                                ->columns(2)
                                ->columnSpanFull()
                                ->createItemButtonLabel('Aggiungi Progetto')
                                ->collapsible(),
                        ]),

                    Tab::make('Impatto e Numeri')
                        ->icon('heroicon-o-chart-bar')
                        ->schema([
                            Repeater::make('content_data.impact_stats')
                                ->defaultItems(0)
                                ->label('Statistiche d\'Impatto')
                                ->schema([
                                    TextInput::make('value')
                                        ->label('Valore (es. 500+ o €50K)')
                                        ->required(),
                                    TextInput::make('label')
                                        ->label('Etichetta / Descrizione (es. Ragazzi Coinvolti)')
                                        ->required(),
                                ])
                                ->columns(2)
                                ->columnSpanFull()
                                ->createItemButtonLabel('Aggiungi Statistica')
                                ->collapsible(),
                        ]),

                    Tab::make('Foto e Video')
                        ->icon('heroicon-o-photo')
                        ->schema(self::mediaTailSchema()),
                ])
                ->columnSpanFull(),
        ];
    }

    /**
     * Schema del form per la pagina Sponsor
     */
    public static function getSponsorSchema(): array
    {
        return [
            Tabs::make('Sponsor')
                ->tabs([
                    Tab::make('Testi Hero')
                        ->icon('heroicon-o-presentation-chart-bar')
                        ->schema([
                            TextInput::make('content_data.hero_subtitle')
                                ->label(EtichetteDeiCampi::HERO_SUBTITLE)
                                ->placeholder('es. I NOSTRI PARTNER'),
                            Textarea::make('content_data.hero_description')
                                ->label(EtichetteDeiCampi::HERO_DESCRIPTION)
                                ->placeholder('es. Grazie al sostegno dei nostri sponsor continuiamo a crescere...'),
                        ]),

                    Tab::make('Call to Action & Statistiche')
                        ->icon('heroicon-o-hand-raised')
                        ->schema([
                            Fieldset::make('Testi Call to Action ("Diventa Partner")')
                                ->schema([
                                    TextInput::make('content_data.cta_subtitle')
                                        ->label('Sottotitolo CTA')
                                        ->placeholder('es. UNISCITI A NOI'),
                                    TextInput::make('content_data.cta_title')
                                        ->label('Titolo CTA')
                                        ->placeholder('es. Diventa Partner'),
                                    Textarea::make('content_data.cta_description')
                                        ->label('Descrizione CTA')
                                        ->placeholder('es. Unisciti alla famiglia della Savino Del Bene Volley...'),
                                    TextInput::make('content_data.cta_button_text')
                                        ->label('Testo Pulsante CTA')
                                        ->placeholder('es. Diventa Partner'),
                                    TextInput::make('content_data.contact_email')
                                        ->label('Email che riceve le richieste')
                                        ->email()
                                        ->helperText('Se vuota si usa l\'email di contatto generale del sito.'),
                                    TextInput::make('content_data.contact_subject')
                                        ->label('Oggetto della mail')
                                        ->placeholder('es. Savino Del Bene Volley — Richiesta di sponsorizzazione')
                                        ->helperText('Viene precompilato nella mail di chi scrive.'),
                                ]),

                            Fieldset::make('Statistiche d\'Impatto')
                                ->schema([
                                    CampiDelleStatistiche::griglia([
                                        ['valore' => 'content_data.stat1_value', 'etichetta' => 'content_data.stat1_label',
                                            'nome' => 'Stat 1', 'esempioValore' => 'es. 2M+', 'esempioEtichetta' => 'es. Social Reach'],
                                        ['valore' => 'content_data.stat2_value', 'etichetta' => 'content_data.stat2_label',
                                            'nome' => 'Stat 2', 'esempioValore' => 'es. 50K+', 'esempioEtichetta' => 'es. Spettatori'],
                                        ['valore' => 'content_data.stat3_value', 'etichetta' => 'content_data.stat3_label',
                                            'nome' => 'Stat 3', 'esempioValore' => 'es. 100+', 'esempioEtichetta' => 'es. Eventi Societari'],
                                    ], 3),
                                ]),
                        ]),
                ])
                ->columnSpanFull(),
        ];
    }

    /**
     * Schema del form per il Settore Giovanile
     */
    public static function getYouthSchema(): array
    {
        return [
            Tabs::make('Settore Giovanile')
                ->tabs([
                    ...YouthTemplateForm::schedaInfoEStatistiche(),
                    ...YouthTemplateForm::schedaFotoDelleSquadre(),
                    ...YouthTemplateForm::schedaScouting(),
                ])
                ->columnSpanFull(),
        ];
    }

    /**
     * Schema del form per la pagina Comunicazione
     */
    public static function getComunicazioneSchema(): array
    {
        return [
            Tabs::make('Comunicazione')
                ->tabs([
                    ...ComunicazioneTemplateForm::schedaAccrediti(),
                    ...ComunicazioneTemplateForm::schedaCartelleStampa(),
                    ...ComunicazioneTemplateForm::schedaContattiMedia(),
                ])
                ->columnSpanFull(),
        ];
    }
}
