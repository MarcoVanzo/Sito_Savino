<?php

namespace App\Http\Controllers;

use App\Enums\StaffType;
use App\Http\Controllers\Concerns\PresentaLeSquadre;
use App\Http\Middleware\ServeSocialCrawlerMeta;
use App\Models\Evento;
use App\Models\Game;
use App\Models\HeroSlide;
use App\Models\IndirizzoDaMappare;
use App\Models\Page;
use App\Models\Player;
use App\Models\PlayerStat;
use App\Models\Post;
use App\Models\Roster;
use App\Models\Season;
use App\Models\SiteSetting;
use App\Models\StaffMember;
use App\Models\Team;
use App\Services\PalmaresPresenter;
use App\Services\SponsorDirectory;
use App\Support\CmsFile;
use App\Support\Diretta\DirettaPerIlSito;
use App\Support\ImmaginiDaPrecaricare;
use App\Support\LiveStream;
use App\Support\MatchDay;
use App\Support\PermalinkVecchioSito;
use App\Support\RedirectGestiti;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class PublicController extends Controller
{
    use PresentaLeSquadre;

    public function home()
    {
        // `/?p=41558` è la forma con cui WordPress indirizza un post senza
        // passare dallo slug, ed è quella che il vecchio feed pubblicava come
        // `guid`: chi ha salvato il guid come link — un aggregatore, un lettore
        // RSS — arriva sulla home con quella query invece che sulla notizia.
        // Si guarda prima di costruire la pagina, che costa una cache e sei
        // query.
        $wpId = request()->integer('p');

        if ($wpId > 0) {
            // Prima il redirect deciso a mano dal pannello (`/?p=<id>`), poi
            // quello automatico; se non c'è nessuno dei due, il vecchio
            // indirizzo finisce nei «404 da mappare».
            $deciso = RedirectGestiti::rispostaPer(request());

            if ($deciso !== null) {
                return $deciso;
            }

            $permalink = PermalinkVecchioSito::perWpId($wpId);

            if ($permalink !== null) {
                return redirect()->to($permalink, 301);
            }

            RedirectGestiti::registraMancante('/?p='.$wpId, IndirizzoDaMappare::ORIGINE_404);
        }

        $locale = app()->getLocale();
        $data = Cache::remember("public:home:{$locale}", now()->addMinutes(5), function () {
            // Prossima partita programmata **della società**: il calendario
            // importato contiene tutto il campionato, quindi senza il vincolo
            // sulla squadra interna la home mostrava la prossima gara di due
            // avversarie.
            $nextGameModel = MatchDay::prossimaGara();

            $nextGame = $nextGameModel !== null ? self::garaPerLaHome($nextGameModel) : null;

            // Ultime 3 news pubblicate
            $latestNews = Post::published()
                ->with('media')
                ->orderByDesc('published_at')
                ->orderByDesc('id')
                ->take(3)
                ->get()
                ->map(fn ($post) => [
                    'id' => $post->id,
                    // Con il ripiego sull'italiano, come l'archivio: nessuna news
                    // ha ancora l'inglese e su /en le tre schede uscivano vuote.
                    'title' => $post->getTranslation('title', app()->getLocale()),
                    'slug' => $post->slug,
                    'excerpt' => $post->getTranslation('excerpt', app()->getLocale()),
                    'published_at' => $post->published_at?->toISOString(),
                    'image_url' => $post->getFirstMediaUrl('cover', 'card') ?: $post->getFirstMediaUrl('cover'),
                    'image_alt' => $post->testoAlternativoDellaCopertina(),
                ])->toArray();

            $heroSlides = HeroSlide::active()->ordered()->with('media')->get()
                ->map(fn ($slide) => [
                    'id' => $slide->id,
                    'title' => $slide->title,
                    'subtitle' => $slide->subtitle,
                    'image' => $slide->immaginiDellHero()['grande'],
                    'image_mobile' => $slide->immaginiDellHero()['mobile'],
                    'cta_text' => $slide->cta_text,
                    'cta_url' => $slide->cta_url,
                ])->toArray();

            return [
                'nextGame' => $nextGame,
                'latestNews' => $latestNews,
                'heroSlides' => $heroSlides,
            ];
        });

        $matchDay = MatchDay::stato();

        return Inertia::render('Public/Home', [
            ...$data,
            'matchDay' => [
                'attivo' => $matchDay['attivo'],
                'inCasa' => $matchDay['in_casa'],
                'gara' => $matchDay['gara'] !== null ? self::garaPerLaHome($matchDay['gara']) : null,
                'popup' => $matchDay['popup'],
                'popupDiretta' => $matchDay['popup_diretta'],
                // Il pulsante della diretta nell'hero, l'unico che da telefono
                // si vede senza scorrere.
                'direttaVicina' => $matchDay['diretta_vicina'],
                // A gara in corso la finestra della diretta si apre da sola.
                'apriDiretta' => $matchDay['apri_diretta'],
                // Lo stesso link del pop-up anche per il pulsante della fascia,
                // che resta quando il pop-up non c'è (gara già cominciata).
                'urlBiglietti' => (string) SiteSetting::get('match_day_popup_url', ''),
            ],
            // Fuori dalla cache della home: la striscia legge quella degli
            // sponsor, che si butta appena la redazione ne salva uno.
            'sponsor' => collect(app(SponsorDirectory::class)->tiers())
                ->flatMap(fn (array $livello) => $livello['sponsors'])
                ->map(fn (array $sponsor) => [
                    'id' => $sponsor['id'],
                    'name' => $sponsor['name'],
                    'website_url' => $sponsor['website_url'],
                    'logo_url' => $sponsor['logo_url'],
                    // `??`: le voci in cache da prima del campo non ce l'hanno.
                    'logo_alt' => $sponsor['logo_alt'] ?? $sponsor['name'],
                ])
                ->values()
                ->all(),
            'bannerPromo' => self::bannerPromozionale(),
            'eventi' => Evento::inArrivo()->with('media')->take(3)->get()
                ->map(fn (Evento $evento) => $evento->perLaHome())
                ->all(),
        ])->withViewData([
            'immaginiDaPrecaricare' => ImmaginiDaPrecaricare::primaSlideDellHero($data['heroSlides']),
        ]);
    }

    /**
     * Il banner fra la partita e i partner, dalle impostazioni della home.
     * Senza immagine non c'è: la redazione lo toglie svuotando il campo.
     *
     * @return array{immagine: string, url: string|null, alt: string}|null
     */
    private static function bannerPromozionale(): ?array
    {
        $immagine = CmsFile::url(SiteSetting::get('banner_promo_immagine'));

        if ($immagine === null) {
            return null;
        }

        $url = trim((string) SiteSetting::get('banner_promo_url', ''));
        $alt = trim((string) SiteSetting::get('banner_promo_alt', ''));

        // `get()` da' la lingua in uso anche quando e' vuota: un inglese non
        // scritto lascerebbe il link senza nome per gli screen reader.
        if ($alt === '') {
            $alt = trim((string) (SiteSetting::perLocale('banner_promo_alt')[config('app.fallback_locale')] ?? ''));
        }

        return [
            'immagine' => $immagine,
            'url' => $url !== '' ? $url : null,
            'alt' => $alt,
        ];
    }

    /**
     * Una gara come la mostra la homepage: stemmi, nomi pubblici e diretta.
     *
     * @return array<string, mixed>
     */
    private static function garaPerLaHome(Game $gara): array
    {
        $dati = $gara->toArray();

        // I loghi vanno letti da Team::logoUrl(), non scelti nel template: la
        // home mostrava lo stemma del Savino su qualunque squadra di casa.
        $dati['home_team']['logo_url'] = $gara->homeTeam?->logoUrl();
        // "Avversaria da definire" nella lingua della pagina.
        $dati['home_team']['name'] = $gara->homeTeam?->nomePubblico();
        $dati['away_team']['name'] = $gara->awayTeam?->nomePubblico();
        $dati['away_team']['logo_url'] = $gara->awayTeam?->logoUrl();
        // «Acquista biglietti» solo in casa: in trasferta li vende l'altra società.
        $dati['in_casa'] = (bool) $gara->homeTeam?->is_internal;
        // Diretta: incorporabile solo dalle piattaforme conosciute, e comunque
        // solo se è un link web — il template lo usa come `href` quando non si
        // può incorporare.
        $dati['stream_url'] = LiveStream::externalUrl($gara->stream_url);
        $dati['stream_embed_url'] = LiveStream::embedUrl($gara->stream_url);
        // Dopo `toArray()`: la diretta con sponsor non deve finire intera nelle props.
        $dati['diretta_sponsor'] = $dati['stream_embed_url'] !== null
            ? DirettaPerIlSito::perLaGara($gara->loadMissing(DirettaPerIlSito::RELAZIONI))
            : null;

        return $dati;
    }

    public function stagione()
    {
        $locale = app()->getLocale();

        return $this->stagioneForTeam('savino-del-bene-volley', 'A1', "public:stagione:{$locale}");
    }

    public function stagioneB1()
    {
        // Stesso nome della voce di menu ("Serie B1 / U19"): è la stessa squadra.
        return $this->stagioneDelVivaio('B1', 'b1', 'Serie B1 / U19');
    }

    public function stagioneU17()
    {
        return $this->stagioneDelVivaio('U17', 'u17', 'Serie C / Under 17');
    }

    public function stagioneU15()
    {
        return $this->stagioneDelVivaio('U15', 'u15', 'Seconda Divisione / Under 15');
    }

    /**
     * La rosa di una squadra del vivaio, scelta per categoria.
     *
     * La categoria e non lo slug: le squadre del vivaio le crea la redazione e
     * il nome cambia con il campionato ("Serie C / Under 17" quest'anno), mentre
     * `teams.category` resta la chiave con cui le riconoscono anche il pannello
     * delle Atlete Youth e il suo filtro.
     *
     * L'etichetta arriva da qui e non dal nome in archivio perché è quella
     * della voce di menu: la pagina e il menu devono dire la stessa cosa.
     */
    private function stagioneDelVivaio(string $categoria, string $chiaveDiCache, string $etichetta): Response
    {
        $locale = app()->getLocale();

        return $this->stagioneForTeam(
            teamSlug: null,
            categoria: $categoria,
            cacheKey: "public:stagione:{$chiaveDiCache}:{$locale}",
            teamLabel: $etichetta,
        );
    }

    /**
     * La pagina di un'atleta della prima squadra: foto, ruolo, numero,
     * nazionalità, altezza, statistiche della stagione (dai tabellini della
     * Lega), carriera nella società, palmarès, notizie e foto.
     *
     * Solo prima squadra: le atlete del vivaio sono quasi tutte minorenni e
     * non hanno una pagina propria. Lo slug è `{id}-{nome-cognome}`: l'id non
     * cambia con la maglia né con la stagione, quindi l'indirizzo resta quello.
     *
     * Niente 404 per un'atleta che esiste: con il nome scritto diversamente
     * (nome corretto in archivio) 301 sullo slug giusto, e se non è più nella
     * prima squadra redirect sulla rosa: 301 se la rosa della stagione c'è,
     * 302 se è ancora vuota (a inizio stagione tutte le atlete sembrerebbero
     * uscite, e un 301 di massa le toglierebbe dall'indice). Uno slug senza
     * atleta resta 404.
     */
    public function stagioneAtleta(string $slug): Response|RedirectResponse
    {
        $id = (int) explode('-', $slug)[0];
        $giocatrice = $id > 0 ? Player::find($id) : null;

        if (! $giocatrice) {
            abort(404);
        }

        $prefisso = app()->getLocale() === config('app.fallback_locale') ? '' : app()->getLocale().'.';
        $riga = ServeSocialCrawlerMeta::rigaDiRosa($giocatrice);

        if (! $riga) {
            return redirect()->route($prefisso.'stagione', [], ServeSocialCrawlerMeta::rosaDellaStagioneCompilata() ? 301 : 302);
        }

        $slugGiusto = $giocatrice->id.'-'.Str::slug($giocatrice->full_name);

        if ($slug !== $slugGiusto) {
            return redirect()->route($prefisso.'stagione.atleta', ['slug' => $slugGiusto], 301);
        }

        $locale = app()->getLocale();

        $dati = Cache::remember("public:atleta:{$giocatrice->id}:{$locale}", now()->addMinutes(10), function () use ($giocatrice, $riga, $slug, $locale): array {
            $giocatrice->load([
                'honours' => fn ($query) => $query->visible(),
                'stats' => fn ($query) => $query
                    ->where('season_id', $riga->season_id)
                    ->where(fn ($scoped) => $scoped->whereNull('team_id')->orWhere('team_id', $riga->team_id)),
            ]);

            $statistiche = $giocatrice->getRelation('stats');
            $stat = $statistiche->firstWhere('team_id', $riga->team_id) ?? $statistiche->first();

            return [
                'atleta' => [
                    'slug' => $slug,
                    'first_name' => $giocatrice->first_name,
                    'last_name' => $giocatrice->last_name,
                    'nationality' => $giocatrice->nationality,
                    // Solo l'anno: la data completa in archivio vale quasi
                    // sempre 1° gennaio (si conosce solo l'anno).
                    'anno_di_nascita' => $giocatrice->date_of_birth?->year,
                    'instagram_url' => $giocatrice->instagramUrl(),
                    'jersey_number' => $riga->jersey_number,
                    'role' => $riga->role,
                    'height_cm' => $riga->height_cm,
                    'official_photo_url' => $riga->official_photo_url,
                    'photo_alt' => $giocatrice->testoAlternativoDellaFoto(conIlNome: true),
                ],
                'seasonName' => $riga->season?->name,
                'statistiche' => $stat instanceof PlayerStat ? [
                    'matchesPlayed' => (int) $stat->matches_played,
                    'setsPlayed' => (int) $stat->sets_played,
                    'points' => (int) $stat->points,
                    'pointsPerSet' => $stat->pointsPerSet(),
                    'attackPoints' => (int) $stat->attack_points,
                    'attackPct' => $stat->attack_pct,
                    'blocks' => (int) $stat->blocks,
                    'aces' => (int) $stat->aces,
                    'receptions' => (int) $stat->receptions,
                    'receptionPositivePct' => $stat->reception_positive_pct,
                ] : null,
                'carriera' => $this->carrieraNellaSocieta($giocatrice),
                'palmares' => app(PalmaresPresenter::class)->forPlayer($giocatrice),
                'notizie' => $this->notizieDellAtleta($giocatrice, $locale),
            ];
        });

        return Inertia::render('Public/Atleta', $dati);
    }

    /**
     * Le stagioni dell'atleta nelle squadre della società, dalla più recente.
     *
     * @return list<array{season: ?string, team: ?string, jersey_number: ?int, role: mixed}>
     */
    private function carrieraNellaSocieta(Player $giocatrice): array
    {
        return Roster::with(['season', 'team'])
            ->where('player_id', $giocatrice->id)
            ->whereHas('team', fn ($query) => $query->where('is_internal', true))
            ->get()
            ->sortByDesc('season_id')
            ->map(fn (Roster $riga) => [
                'season' => $riga->season instanceof Season ? $riga->season->name : null,
                'team' => $riga->team instanceof Team ? $riga->team->name : null,
                'jersey_number' => $riga->jersey_number,
                'role' => $riga->role,
            ])
            ->values()
            ->all();
    }

    /**
     * Le ultime notizie che nominano l'atleta nel titolo. Non c'è un legame
     * fra notizie e atlete in archivio: il nome intero nel titolo è il segno
     * più affidabile, e due atlete con lo stesso cognome non si confondono.
     *
     * @return list<array<string, mixed>>
     */
    private function notizieDellAtleta(Player $giocatrice, string $locale): array
    {
        $nome = trim($giocatrice->first_name.' '.$giocatrice->last_name);

        if ($nome === '') {
            return [];
        }

        return Post::published()
            ->with('media')
            ->where(fn ($query) => $query
                ->where('title', 'like', '%'.$nome.'%')
                ->orWhere('title', 'like', '%'.mb_strtoupper($nome).'%'))
            ->orderByDesc('published_at')
            ->take(4)
            ->get()
            ->map(fn (Post $post) => [
                'id' => $post->id,
                'title' => $post->getTranslation('title', $locale),
                'slug' => $post->slug,
                'published_at' => $post->published_at?->toISOString(),
                'image_url' => $post->getFirstMediaUrl('cover', 'card') ?: $post->getFirstMediaUrl('cover'),
            ])
            ->all();
    }

    /**
     * Logica condivisa per il caricamento roster di un team specifico.
     */
    private function stagioneForTeam(
        ?string $teamSlug,
        string $categoria,
        string $cacheKey,
        ?string $teamLabel = null,
    ): Response {
        // Solo le atlete della prima squadra hanno una pagina propria
        // (stagione.atleta): le giovanili sono quasi tutte minorenni.
        $conLeSchede = $teamSlug === 'savino-del-bene-volley';

        $data = Cache::remember($cacheKey, now()->addMinutes(10), function () use ($teamSlug, $categoria, $conLeSchede) {
            // Lo slug è quello della prima squadra, che è un record storico;
            // le squadre del vivaio si riconoscono dalla categoria. Le due
            // condizioni stanno dentro lo stesso gruppo, altrimenti l'OR
            // scavalcherebbe ogni altro filtro.
            $team = Team::with('media')
                // Solo squadre della societa': `teams` tiene anche le
                // avversarie importate dalla Lega, e una di loro con la
                // categoria valorizzata finirebbe sulla pagina della rosa.
                ->where('is_internal', true)
                ->where(fn ($query) => $query
                    ->when($teamSlug !== null, fn ($q) => $q->where('slug', $teamSlug))
                    ->orWhere('category', $categoria))
                ->first();

            $currentSeason = Season::current()->latest('id')->first() ?? Season::latest('id')->first();

            // Staff tecnico e medico filtrati per sezione (A1 vs Youth)
            $section = $teamSlug === 'savino-del-bene-volley' ? 'a1' : 'youth';

            return [
                ...$this->rosaDellaSquadra($team, $currentSeason, $conLeSchede),
                'staffTecnico' => $this->staffDellaSezione(StaffType::Tecnico, $section),
                'staffMedico' => $this->staffDellaSezione(StaffType::Medico, $section),
            ];
        });

        if ($teamLabel !== null) {
            $data['teamLabel'] = $teamLabel;
        }

        // Le card della prima squadra portano alla pagina dell'atleta; quelle
        // del vivaio non sono link.
        $data['schedeAtlete'] = $conLeSchede;

        return Inertia::render('Public/Stagione', $data);
    }

    /**
     * Rosa, statistiche di stagione e intestazione della squadra.
     *
     * @return array<string, mixed>
     */
    private function rosaDellaSquadra(?Team $team, ?Season $currentSeason, bool $primaSquadra): array
    {
        if (! $team || ! $currentSeason) {
            return ['roster' => [], 'seasonName' => null, 'seasonStats' => [], 'teamInfo' => null];
        }

        $rosterEntries = Roster::with([
            'player',
            // Serve al ripiego della foto ufficiale sulla foto dell'atleta.
            'player.media',
            'media',
            // I totali sono per stagione E per squadra: senza il secondo
            // filtro un'atleta schierata anche in un'altra squadra della
            // società porterebbe qui il bilancio sbagliato. Le righe
            // storiche senza squadra restano incluse, altrimenti la
            // pagina perderebbe i dati importati prima del campo.
            'player.stats' => fn ($query) => $query
                ->where('season_id', $currentSeason->id)
                ->where(fn ($scoped) => $scoped->whereNull('team_id')->orWhere('team_id', $team->id)),
        ])
            ->whereHas('player')
            ->where('team_id', $team->id)
            ->where('season_id', $currentSeason->id)
            ->orderByRaw('jersey_number IS NULL, jersey_number')
            ->orderBy('id')
            ->get();

        return [
            'roster' => $this->presentRoster($rosterEntries, $primaSquadra),
            'seasonName' => $currentSeason->name,
            'seasonStats' => $this->presentSeasonStats($rosterEntries, $team->id),
            'teamInfo' => [
                'name' => $team->name,
                'logo' => $this->teamLogo($team),
            ],
        ];
    }

    /**
     * Staff di una sezione. Le righe senza sezione contano come prima squadra:
     * sono quelle inserite prima che il campo esistesse.
     *
     * @return array<int, array<string, mixed>>
     */
    private function staffDellaSezione(StaffType $type, string $section): array
    {
        return StaffMember::with('media')
            ->where('type', $type)
            ->where(function ($q) use ($section) {
                if ($section === 'a1') {
                    $q->where('section', 'a1')->orWhereNull('section');
                } else {
                    $q->where('section', $section);
                }
            })
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn ($p) => [
                'id' => $p->id,
                'name' => $p->full_name,
                'role' => $p->role,
                'photo_url' => $p->getFirstMediaUrl('staff', 'card') ?: $p->getFirstMediaUrl('staff'),
            ])
            ->toArray();
    }

    /**
     * Rosa pronta per la pagina: la riga di roster così com'è, più lo slug
     * dell'atleta. Palmarès e Instagram stanno nella pagina dell'atleta.
     *
     * @param  Collection<int, Roster>  $rosterEntries
     * @return list<array<string, mixed>>
     */
    private function presentRoster(Collection $rosterEntries, bool $primaSquadra): array
    {
        return $rosterEntries->map(function (Roster $entry) use ($primaSquadra): array {
            $player = $entry->player;

            // Solo i campi che la pagina mostra. Con `toArray()` arrivavano
            // al browser l'intero record dell'atleta, i suoi media, i
            // tabellini e la data di nascita completa — che in archivio vale
            // quasi sempre 1° gennaio, perché si conosce solo l'anno, e che
            // la pagina non mostra (parere del 5/10/2026: ~212 KB di JSON).
            $row = [
                'id' => $entry->id,
                'jersey_number' => $entry->jersey_number,
                'role' => $entry->role,
                'height_cm' => $entry->height_cm,
                'official_photo_url' => $entry->official_photo_url,
                'player' => $player instanceof Player ? [
                    'first_name' => $player->first_name,
                    'last_name' => $player->last_name,
                    'nationality' => $player->nationality,
                    'anno_di_nascita' => $player->date_of_birth?->year,
                ] : null,
            ];

            $row['playerSlug'] = $player instanceof Player
                ? $player->id.'-'.Str::slug($player->full_name)
                : null;

            // Il nome nell'alt solo per la prima squadra: le giovanili sono
            // minorenni.
            $row['photo_alt'] = $player instanceof Player ? $player->testoAlternativoDellaFoto(conIlNome: $primaSquadra) : '';

            return $row;
        })->all();
    }

    /**
     * Totali di stagione della rosa, pronti per la tabella comparativa.
     *
     * Le righe arrivano dalle relazioni già caricate con la rosa: nessuna query
     * aggiuntiva, la pagina resta cachabile com'è.
     *
     * Compaiono solo le atlete che hanno un bilancio in archivio, e la tabella
     * intera sparisce se nessuna ha numeri diversi da zero: le giovanili non
     * hanno tabellini della Lega e una griglia di zeri direbbe il falso.
     *
     * @param  Collection<int, Roster>  $rosterEntries
     * @return list<array<string, mixed>>
     */
    private function presentSeasonStats(Collection $rosterEntries, int $teamId): array
    {
        $rows = [];

        foreach ($rosterEntries as $entry) {
            $player = $entry->player;

            if (! $player instanceof Player) {
                continue;
            }

            // Solo la relazione già caricata: leggerla dal modello scatenerebbe
            // una query per atleta su una pagina che ne mostra quattordici.
            $stats = $player->relationLoaded('stats') ? $player->getRelation('stats') : null;

            if (! $stats instanceof Collection) {
                continue;
            }

            // Con più righe disponibili vince quella della squadra di questa
            // pagina; la riga storica senza squadra è solo un ripiego.
            $stat = $stats->firstWhere('team_id', $teamId) ?? $stats->first();

            if (! $stat instanceof PlayerStat) {
                continue;
            }

            $rows[] = [
                'id' => $entry->id,
                'jersey' => $entry->jersey_number,
                'name' => $player->full_name,
                'role' => $entry->role,
                'playerSlug' => $player->id.'-'.Str::slug($player->full_name),
                'matchesPlayed' => (int) $stat->matches_played,
                'setsPlayed' => (int) $stat->sets_played,
                'points' => (int) $stat->points,
                'pointsPerSet' => $stat->pointsPerSet(),
                // `attacks` sono gli attacchi tentati: i punti realizzati sono
                // `attack_points`, ed è quello che la tabella chiama "Attacco".
                'attackPoints' => (int) $stat->attack_points,
                'attackPct' => $stat->attack_pct,
                'blocks' => (int) $stat->blocks,
                'aces' => (int) $stat->aces,
                'receptions' => (int) $stat->receptions,
                'receptionPositivePct' => $stat->reception_positive_pct,
                'receptionPerfectPct' => $stat->reception_perfect_pct,
            ];
        }

        foreach ($rows as $row) {
            if ($row['matchesPlayed'] > 0
                || $row['setsPlayed'] > 0
                || $row['points'] > 0
                || $row['attackPoints'] > 0
                || $row['blocks'] > 0
                || $row['aces'] > 0
                || $row['receptions'] > 0
            ) {
                return $rows;
            }
        }

        return [];
    }

    public function fotoUfficiale()
    {
        $pdfUrl = SiteSetting::get('official_photo_pdf');

        // `Inertia::location()` e non `redirect()`: la voce di menu e' un
        // `<Link>`, e Inertia seguiva il redirect via XHR fino a Spaces,
        // mostrando il PDF come testo in una finestra sopra la pagina.
        if ($pdfUrl) {
            return Inertia::location(Storage::url($pdfUrl));
        }

        // `back()` seguiva l'URL precedente in sessione e poteva scaricare il
        // visitatore su una rotta interna qualunque (un endpoint JSON, una
        // pagina del pannello). Si torna sempre alla stagione, dove il link
        // vive, e il messaggio resta visibile.
        return redirect()
            ->route(app()->getLocale() === 'it' ? 'stagione' : app()->getLocale().'.stagione')
            ->with('error', __('Foto ufficiale non ancora caricata.'));
    }

    public function staff()
    {
        $locale = app()->getLocale();
        $staffTecnico = Cache::remember("public:staff_tecnico:{$locale}", now()->addMinutes(30), function () {
            return StaffMember::with('media')
                ->where('type', StaffType::Tecnico)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get()
                ->map(fn ($p) => [
                    'id' => $p->id,
                    'name' => $p->full_name,
                    'role' => $p->role,
                    'photo_url' => $p->getFirstMediaUrl('staff', 'card') ?: $p->getFirstMediaUrl('staff'),
                ])
                ->toArray();
        });

        $staffMedico = Cache::remember("public:staff_medico:{$locale}", now()->addMinutes(30), function () {
            return StaffMember::with('media')
                ->where('type', StaffType::Medico)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get()
                ->map(fn ($p) => [
                    'id' => $p->id,
                    'name' => $p->full_name,
                    'role' => $p->role,
                    'photo_url' => $p->getFirstMediaUrl('staff', 'card') ?: $p->getFirstMediaUrl('staff'),
                ])
                ->toArray();
        });

        return Inertia::render('Public/Staff', [
            'staffTecnico' => $staffTecnico,
            'staffMedico' => $staffMedico,
        ]);
    }

    public function sponsor(SponsorDirectory $sponsors)
    {
        $page = Page::where('slug', 'sponsor')->published()->first();

        return Inertia::render('Public/Sponsor', [
            'tiers' => $sponsors->tiers(),
            'page' => $page?->datiPerIlFrontend(),
        ]);
    }

    public function contatti()
    {
        $page = Page::where('slug', 'contatti')->published()->first();

        return Inertia::render('Public/Contatti', [
            'page' => $page?->datiPerIlFrontend(),
        ]);
    }

    public function underConstruction()
    {
        return Inertia::render('Public/UnderConstruction');
    }
}
