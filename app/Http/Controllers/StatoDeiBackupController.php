<?php

namespace App\Http\Controllers;

use App\Services\StatoDeiBackup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/**
 * `GET /api/stato-backup`: lo stato dei backup per chi guarda da fuori (il
 * riepilogo giornaliero, un monitor), nello schema di
 * docs/STANDARD_BACKUP_LOG.md §5. Pubblico: contiene solo date ed esiti.
 * Risponde 200 anche quando è rosso, perché chi legge deve poter leggere il
 * motivo; il rosso sta nel campo `esito`.
 *
 * `POST /api/stato-backup`: i workflow di backup e di verifica del restore
 * dicono cosa hanno fatto. Si autenticano con `Authorization: Bearer <token>`
 * (secret `STATO_BACKUP_TOKEN` del repository); il sito ne conosce solo lo
 * sha256 (`STATO_BACKUP_TOKEN_SHA256`), che può stare in chiaro nella spec:
 * da un'impronta di 256 bit casuali il token non si ricava. Senza impronta
 * configurata ogni POST è rifiutato.
 */
class StatoDeiBackupController extends Controller
{
    private const EVENTI = ['backup-db', 'backup-media', 'verifica-restore'];

    public function __construct(
        private readonly StatoDeiBackup $stato,
    ) {}

    public function mostra(): JsonResponse
    {
        return response()->json($this->stato->stato(), 200, [
            'Cache-Control' => 'no-store',
        ]);
    }

    public function registra(Request $request): Response|JsonResponse
    {
        $impronta = strtolower(trim((string) config('services.stato_backup.token_sha256')));

        if ($impronta === '') {
            return response()->json(['errore' => 'non configurato'], 503);
        }

        $token = (string) $request->bearerToken();

        if ($token === '' || ! hash_equals($impronta, hash('sha256', $token))) {
            return response()->json(['errore' => 'non autorizzato'], 401);
        }

        $dati = $request->validate([
            'evento' => ['required', 'string', Rule::in(self::EVENTI)],
            'destinazioni' => ['array', 'max:2'],
            'destinazioni.*' => ['string', Rule::in(StatoDeiBackup::DESTINAZIONI)],
            'dimensione' => ['nullable', 'integer', 'min:0'],
            'mensile' => ['nullable', 'date_format:Y-m'],
            'fonte' => ['required_if:evento,verifica-restore', 'string', Rule::in(StatoDeiBackup::DESTINAZIONI)],
            'esito' => ['required_if:evento,verifica-restore', 'string', Rule::in([StatoDeiBackup::ESITO_PROVA_OK, StatoDeiBackup::ESITO_PROVA_FALLITA])],
        ]);

        /** @var list<string> $destinazioni */
        $destinazioni = array_values($dati['destinazioni'] ?? []);

        // `evento` è già nell'elenco chiuso: l'ultimo ramo è la verifica del restore.
        if ($dati['evento'] === 'backup-db') {
            $this->stato->registraBackupDelDatabase(
                $destinazioni,
                isset($dati['dimensione']) ? (int) $dati['dimensione'] : null,
                $dati['mensile'] ?? null,
            );
        } elseif ($dati['evento'] === 'backup-media') {
            $this->stato->registraBackupDeiMedia($destinazioni);
        } else {
            $this->stato->registraProvaDiRipristino(
                (string) $dati['fonte'],
                $dati['esito'] === StatoDeiBackup::ESITO_PROVA_OK,
            );
        }

        return response()->noContent();
    }
}
