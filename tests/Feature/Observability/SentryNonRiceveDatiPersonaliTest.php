<?php

namespace Tests\Feature\Observability;

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Route;
use PDOException;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Sentry\Event;
use Sentry\Laravel\Http\SetRequestMiddleware;
use Sentry\SentrySdk;
use Sentry\State\HubInterface;
use Sentry\Transport\Result;
use Sentry\Transport\ResultStatus;
use Sentry\Transport\TransportInterface;
use Tests\TestCase;

/**
 * Con il database spento il POST di accesso spediva a Sentry email e
 * password in chiaro (revisione del 19/12/2026, D1): `send_default_pii`
 * spento non toglie il corpo della richiesta. Qui il client vero di Sentry,
 * con la configurazione del sito, consegna gli eventi a un trasporto finto.
 */
class SentryNonRiceveDatiPersonaliTest extends TestCase
{
    /** @var list<Event> */
    private array $spediti = [];

    protected function setUp(): void
    {
        parent::setUp();

        $spediti = &$this->spediti;
        $trasporto = new class($spediti) implements TransportInterface
        {
            /** @param list<Event> $spediti */
            public function __construct(private array &$spediti) {}

            public function send(Event $event): Result
            {
                $this->spediti[] = $event;

                return new Result(ResultStatus::success(), $event);
            }

            public function close(?int $timeout = null): Result
            {
                return new Result(ResultStatus::success());
            }
        };

        config([
            'sentry.dsn' => 'https://chiave@o0.ingest.sentry.io/1',
            'sentry.transport' => $trasporto,
            'sentry.traces_sample_rate' => 0.0,
        ]);
        $this->app->forgetInstance(HubInterface::class);
        SentrySdk::setCurrentHub($this->app->make(HubInterface::class));

        // In produzione lo registra il provider di Sentry, che all'avvio dei
        // test non lo fa perché il DSN è vuoto: senza, l'evento non avrebbe
        // la richiesta e il test passerebbe per niente.
        $this->app->make(Kernel::class)->pushMiddleware(SetRequestMiddleware::class);
    }

    #[Test]
    public function un_errore_su_un_modulo_non_spedisce_il_corpo_ne_i_cookie(): void
    {
        Route::post('/prova-sentry/accesso', fn () => throw new RuntimeException('database spento'));

        $this->withCookie('sito_session', 'sessione-segreta')
            ->post('/prova-sentry/accesso?token=segreto&utm_source=ig', ['email' => 'cliente@example.com', 'password' => 'Password-Segreta-1'], ['Authorization' => 'Bearer abc'])
            ->assertStatus(500);

        $evento = $this->unicoEvento();
        $tutto = $this->serializzato($evento);

        $this->assertStringNotContainsString('Password-Segreta-1', $tutto);
        $this->assertStringNotContainsString('cliente@example.com', $tutto);
        $this->assertStringNotContainsString('sessione-segreta', $tutto);
        $this->assertStringNotContainsString('Bearer abc', $tutto);
        $this->assertStringNotContainsString('segreto', $tutto);
        $this->assertSame('POST', $evento->getRequest()['method']);
        $this->assertStringEndsWith('/prova-sentry/accesso?utm_source=ig', $evento->getRequest()['url']);
        $this->assertArrayNotHasKey('data', $evento->getRequest());
    }

    #[Test]
    public function l_indirizzo_del_reset_della_password_arriva_senza_token_ne_email(): void
    {
        Route::get('/reset-password/{token}', fn () => throw new RuntimeException('guasto'))->name('prova-sentry.reset');

        $this->get('/reset-password/token-segretissimo?email=cliente%40example.com')->assertStatus(500);

        $richiesta = $this->unicoEvento()->getRequest();
        $this->assertStringEndsWith('/reset-password/[nascosto]', $richiesta['url']);
        $this->assertSame('', $richiesta['query_string'] ?? '');
    }

    #[Test]
    public function un_errore_sql_arriva_con_i_segnaposto_e_senza_i_valori(): void
    {
        Route::get('/prova-sentry/sql', fn () => throw new QueryException(
            'mysql',
            'insert into users (email, password) values (?, ?)',
            ['cliente@example.com', 'hash-segreto'],
            new PDOException("SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry 'cliente@example.com' for key 'users_email_unique'"),
        ));

        $this->get('/prova-sentry/sql')->assertStatus(500);

        $tutto = $this->serializzato($this->unicoEvento());
        $this->assertStringNotContainsString('cliente@example.com', $tutto);
        $this->assertStringNotContainsString('hash-segreto', $tutto);
        $this->assertStringContainsString('insert into users (email, password) values (?, ?)', $tutto);
    }

    private function unicoEvento(): Event
    {
        $this->assertCount(1, $this->spediti);

        return $this->spediti[0];
    }

    private function serializzato(Event $evento): string
    {
        $eccezioni = array_map(fn ($dati) => $dati->getValue(), $evento->getExceptions());
        $breadcrumb = array_map(fn ($voce) => [$voce->getMessage(), $voce->getMetadata()], $evento->getBreadcrumbs());

        return json_encode([$evento->getRequest(), $eccezioni, $breadcrumb, $evento->getExtra(), $evento->getContexts()], JSON_THROW_ON_ERROR);
    }
}
