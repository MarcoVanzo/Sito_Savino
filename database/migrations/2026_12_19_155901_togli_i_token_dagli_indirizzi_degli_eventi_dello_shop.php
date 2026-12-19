<?php

use App\Support\IndirizziRiservati;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Le visite allo shop salvavano l'indirizzo intero: per la conferma d'ordine
 * vuol dire il token che apre nome, indirizzi e codice fiscale senza accesso
 * (83 ordini su 87 al 19/12/2026). Qui si riscrivono le righe già salvate con
 * lo stesso filtro che ora usa TrackShopPageView.
 *
 * A guardie: si tocca solo la riga il cui indirizzo cambia davvero, quindi
 * rilanciarla non fa nulla.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('shop_events')
            ->where('event_type', 'view')
            ->whereNotNull('metadata')
            ->select(['id', 'metadata'])
            ->chunkById(1000, function ($righe): void {
                foreach ($righe as $riga) {
                    $dati = json_decode((string) $riga->metadata, true);

                    if (! is_array($dati)) {
                        continue;
                    }

                    $ripuliti = $dati;
                    foreach (['url', 'referer'] as $campo) {
                        if (isset($dati[$campo]) && is_string($dati[$campo])) {
                            $ripuliti[$campo] = IndirizziRiservati::ripulisci($dati[$campo]);
                        }
                    }

                    if ($ripuliti !== $dati) {
                        DB::table('shop_events')->where('id', $riga->id)->update(['metadata' => json_encode($ripuliti)]);
                    }
                }
            });
    }

    /**
     * Nessun ritorno: i token tolti non devono tornare.
     */
    public function down(): void {}
};
