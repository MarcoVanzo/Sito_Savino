<?php

namespace Tests\Feature\Observability;

use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * `/api/stato-backup`: lo schema del §5 e le regole del rosso del §6
 * (docs/STANDARD_BACKUP_LOG.md), più l'autenticazione dei workflow che lo
 * aggiornano. I dati sono finti: nessun bucket, nessuna rete.
 */
class StatoDeiBackupLeggibileDaFuoriTest extends TestCase
{
    private const TOKEN = 'token-di-prova-dei-workflow';

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.stato_backup.token_sha256' => hash('sha256', self::TOKEN)]);
        $this->travelTo(Carbon::parse('2026-12-30T12:00:00Z'));
    }

    /** @param  array<string, mixed>  $dati */
    private function registra(array $dati, ?string $token = self::TOKEN): TestResponse
    {
        $intestazioni = $token === null ? [] : ['Authorization' => 'Bearer '.$token];

        return $this->postJson('/api/stato-backup', $dati, $intestazioni);
    }

    /** Backup su entrambe le copie e due prove riuscite, all'ora corrente. */
    private function tuttoInOrdine(): void
    {
        $this->registra(['evento' => 'backup-db', 'destinazioni' => ['spaces', 'r2'], 'dimensione' => 16480625, 'mensile' => '2026-12'])->assertNoContent();
        $this->registra(['evento' => 'verifica-restore', 'fonte' => 'spaces', 'esito' => 'ok'])->assertNoContent();
        $this->registra(['evento' => 'verifica-restore', 'fonte' => 'r2', 'esito' => 'ok'])->assertNoContent();
    }

    #[Test]
    public function senza_dati_e_rosso_e_ha_lo_schema_dello_standard(): void
    {
        $this->getJson('/api/stato-backup')
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonStructure([
                'sistema', 'ultimo_backup', 'ultimo_backup_cloud' => ['spaces', 'r2'],
                'ultima_copia_immutabile', 'ultima_prova_ripristino', 'esito_prova_ripristino',
                'esito', 'motivo',
            ])
            ->assertJsonPath('sistema', 'sito-savino')
            ->assertJsonPath('esito', 'rosso')
            ->assertJsonPath('ultimo_backup', null)
            ->assertJsonPath('esito_prova_ripristino', null);
    }

    #[Test]
    public function con_backup_sulle_due_copie_e_prove_riuscite_e_verde(): void
    {
        $this->tuttoInOrdine();

        $this->getJson('/api/stato-backup')
            ->assertOk()
            ->assertJsonPath('esito', 'verde')
            ->assertJsonPath('motivo', null)
            ->assertJsonPath('ultimo_backup', '2026-12-30T12:00:00Z')
            ->assertJsonPath('ultimo_backup_cloud.spaces', '2026-12-30T12:00:00Z')
            ->assertJsonPath('ultima_copia_immutabile', '2026-12-30T12:00:00Z')
            ->assertJsonPath('ultima_prova_ripristino', '2026-12-30T12:00:00Z')
            ->assertJsonPath('esito_prova_ripristino', 'ok')
            ->assertJsonPath('dimensione_ultimo_backup', 16480625)
            ->assertJsonPath('ultimo_backup_mensile', '2026-12');
    }

    #[Test]
    public function un_backup_di_piu_di_ventisei_ore_fa_e_rosso(): void
    {
        $this->tuttoInOrdine();

        $this->travel(25)->hours();
        $this->getJson('/api/stato-backup')->assertJsonPath('esito', 'verde');

        $this->travel(2)->hours();
        $risposta = $this->getJson('/api/stato-backup')->assertJsonPath('esito', 'rosso');

        $this->assertStringContainsString('nessun backup arrivato sul cloud', (string) $risposta->json('motivo'));
        $this->assertStringContainsString('copia immutabile assente', (string) $risposta->json('motivo'));
    }

    #[Test]
    public function senza_la_copia_immutabile_e_rosso_anche_se_spaces_e_fresco(): void
    {
        $this->tuttoInOrdine();
        $this->travel(27)->hours();
        $this->registra(['evento' => 'backup-db', 'destinazioni' => ['spaces']])->assertNoContent();

        $risposta = $this->getJson('/api/stato-backup')->assertJsonPath('esito', 'rosso');

        $this->assertStringNotContainsString('nessun backup arrivato sul cloud', (string) $risposta->json('motivo'));
        $this->assertStringContainsString('copia immutabile assente', (string) $risposta->json('motivo'));
    }

    #[Test]
    public function una_prova_di_ripristino_fallita_su_una_copia_e_rossa(): void
    {
        $this->tuttoInOrdine();
        $this->registra(['evento' => 'verifica-restore', 'fonte' => 'r2', 'esito' => 'fallita'])->assertNoContent();

        $risposta = $this->getJson('/api/stato-backup')
            ->assertJsonPath('esito', 'rosso')
            ->assertJsonPath('esito_prova_ripristino', 'fallita');

        $this->assertStringContainsString('fallita (r2)', (string) $risposta->json('motivo'));
    }

    #[Test]
    public function una_prova_di_ripristino_di_piu_di_otto_giorni_fa_e_rossa(): void
    {
        $this->tuttoInOrdine();

        // Il giornaliero continua ad arrivare, la verifica settimanale no.
        $this->travel(9)->days();
        $this->registra(['evento' => 'backup-db', 'destinazioni' => ['spaces', 'r2']])->assertNoContent();

        $risposta = $this->getJson('/api/stato-backup')->assertJsonPath('esito', 'rosso');

        $this->assertStringContainsString('nessuna prova di ripristino', (string) $risposta->json('motivo'));
    }

    #[Test]
    public function la_prova_che_conta_e_la_piu_vecchia_fra_le_due_copie(): void
    {
        $this->tuttoInOrdine();
        $this->travel(9)->days();
        $this->registra(['evento' => 'backup-db', 'destinazioni' => ['spaces', 'r2']])->assertNoContent();
        $this->registra(['evento' => 'verifica-restore', 'fonte' => 'spaces', 'esito' => 'ok'])->assertNoContent();

        $this->getJson('/api/stato-backup')
            ->assertJsonPath('esito', 'rosso')
            ->assertJsonPath('ultima_prova_ripristino', '2026-12-30T12:00:00Z');
    }

    #[Test]
    public function i_media_compaiono_ma_non_cambiano_l_esito(): void
    {
        $this->tuttoInOrdine();
        $this->registra(['evento' => 'backup-media', 'destinazioni' => ['r2']])->assertNoContent();

        $this->getJson('/api/stato-backup')
            ->assertJsonPath('esito', 'verde')
            ->assertJsonPath('ultimo_backup_media.r2', '2026-12-30T12:00:00Z')
            ->assertJsonPath('ultimo_backup_media.spaces', null);
    }

    #[Test]
    public function lo_stato_non_dice_bucket_host_ne_file(): void
    {
        $this->tuttoInOrdine();

        $testo = $this->getJson('/api/stato-backup')->getContent();

        foreach (['sito-savino-backups', 'digitaloceanspaces', 'cloudflarestorage', '.sql', '.gpg', 'db/'] as $vietato) {
            $this->assertStringNotContainsString($vietato, (string) $testo);
        }
    }

    #[Test]
    public function senza_token_o_con_quello_sbagliato_l_aggiornamento_e_rifiutato(): void
    {
        $this->registra(['evento' => 'backup-db', 'destinazioni' => ['spaces']], null)->assertUnauthorized();
        $this->registra(['evento' => 'backup-db', 'destinazioni' => ['spaces']], 'altro-token')->assertUnauthorized();

        $this->getJson('/api/stato-backup')->assertJsonPath('ultimo_backup', null);
    }

    #[Test]
    public function senza_impronta_configurata_ogni_aggiornamento_e_rifiutato(): void
    {
        config(['services.stato_backup.token_sha256' => null]);

        $this->registra(['evento' => 'backup-db', 'destinazioni' => ['spaces']])->assertStatus(503);
        $this->registra(['evento' => 'backup-db', 'destinazioni' => ['spaces']], '')->assertStatus(503);
    }

    #[Test]
    public function eventi_e_destinazioni_fuori_elenco_sono_rifiutati(): void
    {
        $this->registra(['evento' => 'altro'])->assertUnprocessable();
        $this->registra(['evento' => 'backup-db', 'destinazioni' => ['s3']])->assertUnprocessable();
        $this->registra(['evento' => 'backup-db', 'destinazioni' => ['spaces'], 'mensile' => '2026-13'])->assertUnprocessable();
        $this->registra(['evento' => 'verifica-restore', 'fonte' => 'spaces'])->assertUnprocessable();
        $this->registra(['evento' => 'verifica-restore', 'fonte' => 'spaces', 'esito' => 'boh'])->assertUnprocessable();

        $this->getJson('/api/stato-backup')->assertJsonPath('ultimo_backup', null);
    }

    #[Test]
    public function un_backup_senza_destinazioni_non_conta_come_arrivato(): void
    {
        $this->registra(['evento' => 'backup-db', 'destinazioni' => []])->assertNoContent();

        $this->getJson('/api/stato-backup')
            ->assertJsonPath('ultimo_backup', null)
            ->assertJsonPath('esito', 'rosso');
    }
}
