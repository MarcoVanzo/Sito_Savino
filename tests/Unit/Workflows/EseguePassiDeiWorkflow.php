<?php

namespace Tests\Unit\Workflows;

use Illuminate\Support\Facades\File;
use RuntimeException;
use Symfony\Component\Process\Process;
use Symfony\Component\Yaml\Yaml;

/**
 * Esegue lo script vero di un passo di un workflow GitHub Actions, con i
 * programmi esterni sostituiti da quelli finti di tests/Fixtures/Workflows/bin
 * (`aws` su un bucket in una cartella, `gh`, `date` con orologio fisso).
 *
 * I workflow di backup e di deploy non hanno altro modo di essere provati
 * prima di girare sui bucket e sul DB veri: qui si prova la loro logica
 * bash, non i servizi.
 */
trait EseguePassiDeiWorkflow
{
    /** La cartella che fa da S3: `<bucket>/<chiave>`. */
    protected string $s3;

    protected function preparaIlBucketFinto(): void
    {
        $this->s3 = sys_get_temp_dir().'/s3-finto-'.bin2hex(random_bytes(6));
        File::ensureDirectoryExists($this->s3);
        touch($this->s3.'/.chiamate');
        File::ensureDirectoryExists($this->s3.'/.lavoro');
    }

    protected function tearDown(): void
    {
        if (isset($this->s3)) {
            File::deleteDirectory($this->s3);
        }

        parent::tearDown();
    }

    /**
     * Lo script `run:` di un passo, cercato per `id` o per `name`.
     */
    protected function scriptDelPasso(string $workflow, string $job, string $passo): string
    {
        $definizione = Yaml::parseFile(base_path('.github/workflows/'.$workflow));

        foreach ($definizione['jobs'][$job]['steps'] as $step) {
            if (($step['id'] ?? null) === $passo || ($step['name'] ?? null) === $passo) {
                return $step['run'];
            }
        }

        throw new RuntimeException("Passo «{$passo}» non trovato in {$workflow} ({$job}).");
    }

    /**
     * Esegue il passo con bash e restituisce esito, output e ciò che il passo
     * ha scritto in `$GITHUB_OUTPUT`.
     *
     * @param  array<string, string>  $ambiente
     * @return array{esito: int, output: string, uscite: array<string, string>}
     */
    protected function eseguiIlPasso(string $workflow, string $job, string $passo, array $ambiente = []): array
    {
        $script = tempnam(sys_get_temp_dir(), 'passo-');
        $uscite = tempnam(sys_get_temp_dir(), 'github-output-');
        file_put_contents($script, $this->scriptDelPasso($workflow, $job, $passo));

        // La cartella di lavoro del runner: i file che il passo scarica non
        // finiscono nel repository.
        $processo = new Process(['bash', $script], isset($this->s3) ? $this->s3.'/.lavoro' : sys_get_temp_dir(), [
            'PATH' => base_path('tests/Fixtures/Workflows/bin').':'.getenv('PATH'),
            'FAKE_S3' => $this->s3 ?? sys_get_temp_dir(),
            'GITHUB_OUTPUT' => $uscite,
            'GITHUB_ENV' => '/dev/null',
            'OROLOGIO_CONTATORE' => tempnam(sys_get_temp_dir(), 'orologio-'),
            ...$ambiente,
        ]);
        $processo->setTimeout(60)->run();

        $coppie = [];
        foreach (file($uscite, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $riga) {
            [$chiave, $valore] = array_pad(explode('=', $riga, 2), 2, '');
            $coppie[$chiave] = $valore;
        }

        @unlink($script);
        @unlink($uscite);

        return [
            'esito' => (int) $processo->getExitCode(),
            'output' => $processo->getOutput().$processo->getErrorOutput(),
            'uscite' => $coppie,
        ];
    }

    /**
     * Esegue uno script di `scripts/` con gli stessi programmi finti, dando
     * `$input` sullo standard input (le risposte alle domande dello script).
     *
     * @param  list<string>  $argomenti
     * @param  array<string, string>  $ambiente
     * @return array{esito: int, output: string}
     */
    protected function eseguiLoScript(string $script, array $argomenti = [], string $input = '', array $ambiente = []): array
    {
        $processo = new Process(['bash', base_path('scripts/'.$script), ...$argomenti], $this->s3.'/.lavoro', [
            'PATH' => base_path('tests/Fixtures/Workflows/bin').':'.getenv('PATH'),
            'FAKE_S3' => $this->s3,
            // Il profilo di chi lancia i test non entra negli script.
            'AWS_PROFILE' => false,
            ...$ambiente,
        ]);
        $processo->setInput($input)->setTimeout(60)->run();

        return [
            'esito' => (int) $processo->getExitCode(),
            'output' => $processo->getOutput().$processo->getErrorOutput(),
        ];
    }

    /** Mette un oggetto nel bucket finto, con la data di caricamento voluta. */
    protected function mettiNelBucket(string $bucket, string $chiave, string $contenuto, ?string $caricatoIl = null): void
    {
        $percorso = "{$this->s3}/{$bucket}/{$chiave}";
        File::ensureDirectoryExists(dirname($percorso));
        file_put_contents($percorso, $contenuto);

        if ($caricatoIl !== null) {
            touch($percorso, strtotime($caricatoIl));
        }
    }

    /** @return list<string> le chiavi presenti nel bucket sotto un prefisso */
    protected function chiaviNelBucket(string $bucket, string $prefisso = ''): array
    {
        $radice = "{$this->s3}/{$bucket}";

        if (! is_dir($radice)) {
            return [];
        }

        $chiavi = array_map(
            fn (\SplFileInfo $file): string => ltrim(substr($file->getPathname(), strlen($radice)), '/'),
            File::allFiles($radice),
        );
        sort($chiavi);

        return array_values(array_filter($chiavi, fn (string $chiave): bool => str_starts_with($chiave, $prefisso)));
    }
}
