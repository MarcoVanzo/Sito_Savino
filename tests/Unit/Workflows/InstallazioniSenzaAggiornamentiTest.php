<?php

namespace Tests\Unit\Workflows;

use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * Un `apt-get install` senza `--no-upgrade` aggiorna anche i pacchetti già
 * presenti sul runner: il mysql-server preinstallato ha fatto fallire un
 * backup così (#287).
 */
class InstallazioniSenzaAggiornamentiTest extends TestCase
{
    #[Test]
    public function ogni_apt_get_install_dei_workflow_ha_no_upgrade(): void
    {
        $senza = [];

        foreach (Finder::create()->files()->in(base_path('.github/workflows'))->name('*.yml') as $file) {
            foreach (file($file->getPathname()) as $numero => $riga) {
                if (str_contains($riga, 'apt-get install') && ! str_contains($riga, '--no-upgrade')) {
                    $senza[] = $file->getFilename().':'.($numero + 1);
                }
            }
        }

        $this->assertSame([], $senza);
    }
}
