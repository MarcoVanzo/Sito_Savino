<?php

namespace Tests\Feature\Shop;

use App\Enums\OrderStatus;
use App\Enums\PaymentGateway;
use App\Models\Order;
use App\Services\AvvisoTecnico;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;
use Tests\TestCase;

/**
 * Con il webhook di Stripe rotto (segreto copiato male, endpoint spento) un
 * pagamento incassato restava un ordine «in attesa», e dopo un'ora
 * `order:check-unpaid` lo annullava con email al cliente, senza che nessuno
 * se ne accorgesse (revisione del 19/12/2026, M5).
 */
class PagamentoStripeSenzaWebhookTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, mixed>|null sessione restituita da Stripe; null = nessuna */
    public ?array $sessioneSuStripe = null;

    public bool $stripeGiu = false;

    /** @var list<string> */
    public array $chiamate = [];

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        config()->set('services.stripe.secret', 'sk_test_finto');
        config()->set('services.stripe.webhook_secret', 'whsec_giusto');
        config()->set('services.avvisi.email', 'allarmi@example.test');

        $test = $this;
        ApiRequestor::setHttpClient(new class($test) implements ClientInterface
        {
            public function __construct(private PagamentoStripeSenzaWebhookTest $test) {}

            public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null)
            {
                $this->test->chiamate[] = strtoupper($method).' '.parse_url($absUrl, PHP_URL_PATH);

                if ($this->test->stripeGiu) {
                    throw new RuntimeException('Stripe irraggiungibile');
                }

                if (str_ends_with((string) parse_url($absUrl, PHP_URL_PATH), '/v1/checkout/sessions')) {
                    $dati = $this->test->sessioneSuStripe !== null ? [$this->test->sessioneSuStripe] : [];

                    return [json_encode(['object' => 'list', 'url' => '/v1/checkout/sessions', 'has_more' => false, 'data' => $dati]), 200, []];
                }

                return [json_encode($this->test->sessioneSuStripe ?? ['id' => 'cs_altro', 'object' => 'checkout.session', 'status' => 'open', 'mode' => 'payment', 'metadata' => []]), 200, []];
            }
        });
    }

    protected function tearDown(): void
    {
        ApiRequestor::setHttpClient(null);

        parent::tearDown();
    }

    #[Test]
    public function il_cliente_che_torna_da_stripe_trova_l_ordine_pagato_anche_senza_webhook(): void
    {
        $order = $this->ordineInAttesa();
        $this->sessioneSuStripe = $this->sessione($order, 'paid');

        $this->get($order->successUrl().'?session_id=cs_test_1')->assertOk();

        $order->refresh();
        $this->assertSame(OrderStatus::Paid, $order->status);
        $this->assertSame('pi_test_1', $order->payment_id);
    }

    #[Test]
    public function una_sessione_di_un_altro_ordine_non_conferma_niente(): void
    {
        $order = $this->ordineInAttesa();
        $altro = $this->ordineInAttesa();
        $this->sessioneSuStripe = $this->sessione($altro, 'paid');

        $this->get($order->successUrl().'?session_id=cs_test_1')->assertOk();

        $this->assertSame(OrderStatus::Pending, $order->refresh()->status);
        $this->assertSame(OrderStatus::Pending, $altro->refresh()->status);
    }

    #[Test]
    public function prima_di_annullare_si_chiede_a_stripe_e_il_pagamento_trovato_si_registra_e_si_segnala(): void
    {
        $order = $this->ordineInAttesa();
        $this->sessioneSuStripe = $this->sessione($order, 'paid');

        $this->travel(2)->hours();
        $this->artisan('order:check-unpaid')->assertSuccessful();

        $order->refresh();
        $this->assertSame(OrderStatus::Paid, $order->status);
        $this->assertSame('pi_test_1', $order->payment_id);
        $this->assertTrue($this->avvisoMandato('stripe-incasso-senza-webhook'));
    }

    #[Test]
    public function senza_pagamento_su_stripe_l_ordine_abbandonato_si_annulla(): void
    {
        $order = $this->ordineInAttesa();

        $this->travel(2)->hours();
        $this->artisan('order:check-unpaid')->assertSuccessful();

        $this->assertSame(OrderStatus::Cancelled, $order->refresh()->status);
        $this->assertContains('GET /v1/checkout/sessions', $this->chiamate);
    }

    #[Test]
    public function se_stripe_non_risponde_l_ordine_non_si_annulla(): void
    {
        $order = $this->ordineInAttesa();
        $this->stripeGiu = true;

        $this->travel(2)->hours();
        $this->artisan('order:check-unpaid')->assertSuccessful();

        $this->assertSame(OrderStatus::Pending, $order->refresh()->status);
        $this->assertTrue($this->avvisoMandato('stripe-controllo-annulli'));
    }

    #[Test]
    public function un_evento_di_stripe_con_la_firma_sbagliata_manda_un_avviso(): void
    {
        $corpo = json_encode(['id' => 'evt_1', 'object' => 'event', 'type' => 'checkout.session.completed', 'data' => ['object' => []]]);
        $t = time();
        $firma = hash_hmac('sha256', "{$t}.{$corpo}", 'whsec_sbagliato');

        $this->call('POST', '/api/webhooks/stripe', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => "t={$t},v1={$firma}",
        ], $corpo)->assertStatus(400);

        $this->assertTrue($this->avvisoMandato('stripe-webhook-rifiutato'));
    }

    #[Test]
    public function un_post_a_caso_sul_webhook_non_manda_avvisi(): void
    {
        $this->call('POST', '/api/webhooks/stripe', [], [], [], ['CONTENT_TYPE' => 'application/json'], '{"ciao":1}')->assertStatus(400);

        $this->assertFalse($this->avvisoMandato('stripe-webhook-rifiutato'));
    }

    private function ordineInAttesa(): Order
    {
        $order = Order::factory()->create(['user_id' => null]);
        $order->forceFill([
            'status' => OrderStatus::Pending,
            'payment_gateway' => PaymentGateway::Stripe,
            'payment_id' => null,
            'paid_at' => null,
            'total_price' => 40.00,
        ])->save();

        return $order->refresh();
    }

    /** @return array<string, mixed> */
    private function sessione(Order $order, string $statoPagamento): array
    {
        return [
            'object' => 'checkout.session',
            'id' => 'cs_test_1',
            'mode' => 'payment',
            'status' => 'complete',
            'payment_intent' => 'pi_test_1',
            'payment_status' => $statoPagamento,
            'amount_total' => 4000,
            'metadata' => ['order_id' => (string) $order->id],
        ];
    }

    /** L'avviso è partito se il suo silenziatore è acceso (AvvisoTecnico, Mail::raw). */
    private function avvisoMandato(string $chiave): bool
    {
        return AvvisoTecnico::memoria()->has('avviso-tecnico:'.$chiave);
    }
}
