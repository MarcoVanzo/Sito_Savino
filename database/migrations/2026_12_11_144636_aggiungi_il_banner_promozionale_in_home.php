<?php

use App\Models\SiteSetting;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Il banner promozionale fra «Prossima partita» e i partner (es. la Guida al
 * Volley), nel gruppo `home` (`SiteSetting::set()` metterebbe le chiavi nel
 * gruppo predefinito, CLAUDE.md §14). Nasce vuoto: senza immagine non si vede.
 */
return new class extends Migration
{
    /** @var array<string, array{type: string, label: string}> */
    private const CHIAVI = [
        'banner_promo_immagine' => ['type' => 'string', 'label' => 'Banner promozionale: immagine'],
        'banner_promo_url' => ['type' => 'string', 'label' => 'Banner promozionale: link'],
        'banner_promo_alt' => ['type' => 'text', 'label' => 'Banner promozionale: testo alternativo'],
    ];

    public function up(): void
    {
        $ordine = (int) DB::table('site_settings')->where('group', 'home')->max('sort_order');

        foreach (self::CHIAVI as $chiave => $campo) {
            if (DB::table('site_settings')->where('key', $chiave)->exists()) {
                continue;
            }

            DB::table('site_settings')->insert([
                'key' => $chiave,
                'value' => '',
                'type' => $campo['type'],
                'group' => 'home',
                'label' => $campo['label'],
                'sort_order' => ++$ordine,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        SiteSetting::clearCache();
    }

    public function down(): void
    {
        DB::table('site_settings')->whereIn('key', array_keys(self::CHIAVI))->delete();
        SiteSetting::clearCache();
    }
};
