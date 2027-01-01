<?php

namespace Tests\Unit\Workflows;

use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Yaml\Yaml;
use Tests\TestCase;

/**
 * Il token di un job ha solo i permessi che usa: `issues: write` serve al
 * job che apre la issue di fallimento (con github-script), non a quello che
 * maneggia dump e chiavi dei bucket.
 */
class PermessiDeiJobTest extends TestCase
{
    #[Test]
    public function issues_write_solo_nei_job_che_aprono_issue(): void
    {
        $superflui = [];

        foreach (Finder::create()->files()->in(base_path('.github/workflows'))->name('*.yml') as $file) {
            foreach (Yaml::parseFile($file->getPathname())['jobs'] as $nome => $job) {
                if (($job['permissions']['issues'] ?? null) !== 'write') {
                    continue;
                }

                $usaGithubScript = collect($job['steps'] ?? [])
                    ->contains(fn (array $passo): bool => str_starts_with($passo['uses'] ?? '', 'actions/github-script@'));

                if (! $usaGithubScript) {
                    $superflui[] = $file->getFilename().' → '.$nome;
                }
            }
        }

        $this->assertSame([], $superflui);
    }
}
