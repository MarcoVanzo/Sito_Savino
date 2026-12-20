<?php

namespace App\Services\Cev;

use App\Services\AvvisoTecnico;

/**
 * Conta i giri consecutivi in cui il portale della CEV era irraggiungibile e
 * dice quando avvisare.
 *
 * Il 19 e il 20/12/2026 il portale dava 503 a intermittenza: circa un giro su
 * due falliva, quello dopo recuperava tutto, e ogni volta partiva un errore su
 * Sentry. Come per la Lega (LvfSyncHealth) si avvisa alla soglia e poi di rado.
 *
 * Il conto sta in AvvisoTecnico::memoria(), che sopravvive al `cache:clear`
 * dei rilasci.
 */
class GuastiDelPortaleCev
{
    public const CHIAVE = 'cev-sync:guasti-consecutivi';

    /**
     * Registra un giro a vuoto e restituisce quanti sono di fila.
     */
    public function registra(): int
    {
        $guasti = (int) AvvisoTecnico::memoria()->get(self::CHIAVE, 0) + 1;

        AvvisoTecnico::memoria()->forever(self::CHIAVE, $guasti);

        return $guasti;
    }

    public function azzera(): void
    {
        AvvisoTecnico::memoria()->forget(self::CHIAVE);
    }

    public function daSegnalare(int $guasti): bool
    {
        $soglia = max(1, (int) config('services.cev.failure_alert_threshold', 3));
        $ogni = max(1, (int) config('services.cev.failure_alert_repeat_every', 24));

        return $guasti >= $soglia && ($guasti - $soglia) % $ogni === 0;
    }
}
