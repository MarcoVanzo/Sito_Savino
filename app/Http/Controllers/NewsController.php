<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Post;
use App\Services\NewsFeedBuilder;
use App\Support\IndirizziPerLingua;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;

class NewsController extends Controller
{
    /**
     * Mostra la lista delle notizie pubblicate.
     */
    public function index(): Response
    {
        $page = max(1, min((int) request()->query('page', '1'), 100));
        $locale = app()->getLocale();

        $categorySlug = request()->query('categoria') ?: request()->query('category');
        $category = $categorySlug
            ? Category::where('slug', $categorySlug)->firstOrFail()
            : null;

        $categoryKey = $category !== null ? $category->slug : 'all';
        $cacheKey = 'public:news:'.$locale.':cat:'.$categoryKey.':page:'.$page;

        $posts = Cache::remember($cacheKey, now()->addMinutes(5), function () use ($page, $category) {
            $paginator = Post::published()
                // Dell'autore serve solo il nome: vedi publicAuthor().
                ->with(['author:id,name', 'categories', 'media'])
                ->when($category, fn ($query) => $query->whereHas(
                    'categories',
                    fn ($q) => $q->where('categories.id', $category->id)
                ))
                ->orderByDesc('published_at')
                ->orderByDesc('id')
                ->paginate(12, ['*'], 'page', $page)
                // L'elenco resta in cache per tutti: nei link entrano solo il
                // filtro e l'indirizzo del sito, mai i parametri (`fbclid`,
                // `utm_*`) né la porta della richiesta che l'ha costruito.
                ->withPath(url()->current())
                ->appends($category !== null ? ['categoria' => $category->slug] : []);

            // Trasformiamo ogni post per estrarre la traduzione nella locale corrente prima di cacharlo.
            // ->through() restituisce un NUOVO paginator, non modifica l'originale.
            $transformed = $paginator->through(fn ($post) => $this->voceDellElenco($this->postToArray($post)));

            return $transformed->toArray();
        });

        // La ripulitura avviene anche all'uscita dalla cache: le chiavi scritte
        // prima di questa correzione contengono il post intero (testo, media,
        // autore) e restano valide per qualche minuto dopo il deploy.
        $posts['data'] = array_map($this->voceDellElenco(...), $posts['data'] ?? []);

        return Inertia::render('Public/News', [
            'posts' => $posts,
            'categories' => $this->publishedCategories($locale),
            'activeCategory' => $category?->slug,
        ]);
    }

    /**
     * Categorie da mostrare nei filtri: solo quelle che hanno almeno una
     * notizia pubblicata, altrimenti il lettore trova filtri che portano a
     * una pagina vuota.
     */
    private function publishedCategories(string $locale): array
    {
        return Cache::remember('public:news_categories:'.$locale, now()->addMinutes(30), function () {
            return Category::query()
                ->whereHas('posts', $this->onlyPublished(...))
                ->withCount(['posts' => $this->onlyPublished(...)])
                // L'ordine lo decide la redazione dal pannello: alfabetico
                // metteva "Challenge Cup" prima della stagione in corso.
                // Posizione 0 vuol dire "non assegnata" e va in fondo, non in
                // cima: a parita' resta l'ordine alfabetico.
                ->orderByRaw('sort_order = 0')
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get(['id', 'name', 'slug'])
                ->map(fn (Category $category) => [
                    'name' => $category->name,
                    'slug' => $category->slug,
                    'count' => $category->posts_count,
                ])
                ->all();
        });
    }

    /**
     * Restringe una query sui post a quelli pubblicati.
     *
     * Metodo separato invece di una closure anonima perché così il tipo della
     * relazione resta noto all'analisi statica.
     *
     * @param  Builder<Post>  $query
     * @return Builder<Post>
     */
    private function onlyPublished(Builder $query): Builder
    {
        return $query->published();
    }

    /**
     * Feed RSS delle notizie, nella lingua della richiesta.
     *
     * Serve alla Lega Pallavolo Serie A Femminile, che lo legge con un
     * aggregatore: non è una pagina del sito e non passa da Inertia.
     */
    public function feed(NewsFeedBuilder $builder): HttpResponse
    {
        return response($builder->render(app()->getLocale()), 200, [
            'Content-Type' => 'application/rss+xml; charset=utf-8',
            'Cache-Control' => 'public, max-age=1800',
        ]);
    }

    /**
     * Mostra il dettaglio di una singola notizia.
     */
    public function show(string $slug): Response
    {
        $locale = app()->getLocale();

        /** @var array{post: array, relatedPosts: array, lingue?: list<string>} $data `lingue` manca nelle voci in cache di prima */
        $data = Cache::remember("public:news:{$locale}:{$slug}", now()->addMinutes(10), function () use ($slug) {
            $post = Post::published()
                ->with(['author:id,name', 'categories', 'tags', 'media'])
                ->where('slug', $slug)
                ->firstOrFail();

            $relatedPosts = Post::published()
                ->whereHas('categories', function ($q) use ($post) {
                    $q->whereIn('categories.id', $post->categories->pluck('id'));
                })
                ->where('id', '!=', $post->id)
                ->orderByDesc('published_at')
                ->orderByDesc('id')
                ->take(3)
                ->get()
                ->map(fn ($p) => $this->voceDellElenco($this->postToArray($p)))
                ->values()
                ->toArray();

            return [
                'post' => $this->postToArray($post),
                'relatedPosts' => $relatedPosts,
                'lingue' => array_values(array_filter(
                    IndirizziPerLingua::lingue(),
                    fn (string $lingua) => $post->tradottoIn($lingua),
                )),
            ];
        });

        return Inertia::render('Public/NewsDetail', [
            'post' => $this->publicAuthor($data['post']),
            'relatedPosts' => array_map($this->voceDellElenco(...), $data['relatedPosts']),
        ])->withViewData([
            // Le lingue in cui la notizia e' scritta: le altre non entrano
            // negli hreflang e, aperte, sono noindex (app.blade.php). Una
            // voce in cache di prima non le ha: per dieci minuti resta com'era.
            'lingueDellaPagina' => $data['lingue'] ?? null,
        ]);
    }

    /**
     * Converte un Post in array risolvendo i campi translatable dalla forma array {"it":"..."}
     * alla stringa nella locale corrente dell'applicazione.
     *
     * Gestisce sia oggetti Eloquent Post che array già serializzati (da cache).
     */
    private function postToArray(Post|array $post): array
    {
        $locale = app()->getLocale();

        if ($post instanceof Post) {
            $translatable = $post->translatable;
            $data = $post->toArray();
            // Il testo alternativo della copertina, gia' con il ripiego sul titolo.
            $data['image_alt'] = $post->testoAlternativoDellaCopertina($locale);
        } else {
            // Dati già in forma array (dalla cache)
            $translatable = (new Post)->translatable;
            $data = $post;
        }

        foreach ($translatable as $field) {
            if (! isset($data[$field])) {
                continue;
            }

            if (is_array($data[$field])) {
                // Il campo è un array di traduzioni {"it":"...", "en":"..."} — estrai la locale corrente
                $data[$field] = $data[$field][$locale]
                    ?? $data[$field][array_key_first($data[$field])]
                    ?? '';
            } elseif (is_string($data[$field])) {
                // Se è una stringa JSON (double encoding), decodifica e poi estrai
                $decoded = json_decode($data[$field], true);
                if (is_array($decoded)) {
                    $data[$field] = $decoded[$locale]
                        ?? $decoded[array_key_first($decoded)]
                        ?? $data[$field];
                }
            }
        }

        return $this->publicAuthor($data);
    }

    /**
     * Una notizia come la mostrano l'elenco e le correlate: titolo, data,
     * sommario e copertina. Il testo intero, i meta, le categorie e i media
     * con tutte le loro colonne restano al dettaglio: nell'elenco erano
     * quasi tutto il JSON della pagina (audit SEO del 14/10/2026). L'autore
     * non compare in nessuna delle due liste, quindi non parte.
     *
     * Accetta anche le voci in cache scritte prima, con il post intero.
     *
     * @param  array<string, mixed>  $post
     * @return array{id: mixed, slug: mixed, title: mixed, excerpt: mixed, published_at: mixed, image: ?string, image_alt: mixed}
     */
    private function voceDellElenco(array $post): array
    {
        $copertina = array_key_exists('image', $post)
            ? $post['image']
            : ($post['media'][0]['original_url'] ?? null);

        return [
            'id' => $post['id'] ?? null,
            'slug' => $post['slug'] ?? null,
            'title' => $post['title'] ?? null,
            'excerpt' => $post['excerpt'] ?? null,
            'published_at' => $post['published_at'] ?? null,
            'image' => is_string($copertina) && $copertina !== '' ? $copertina : null,
            'image_alt' => $post['image_alt'] ?? ($post['title'] ?? null),
        ];
    }

    /**
     * Riduce l'autore al solo nome, l'unico campo che il frontend mostra
     * (NewsDetail.vue). Le pagine delle notizie sono pubbliche e in cache:
     * serializzare il model intero pubblicava email, telefono, indirizzo,
     * ruolo e id cliente Stripe di chi scrive.
     *
     * @param  array<string, mixed>  $post
     * @return array<string, mixed>
     */
    private function publicAuthor(array $post): array
    {
        if (! array_key_exists('author', $post)) {
            return $post;
        }

        $author = $post['author'];
        $post['author'] = is_array($author) && isset($author['name'])
            ? ['name' => $author['name']]
            : null;

        return $post;
    }
}
