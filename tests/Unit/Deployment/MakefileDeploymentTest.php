<?php

declare(strict_types=1);

use Symfony\Component\Process\Process;

\test('production deploys without seeders or shared cache flushes and fails closed', function (): void {
    $process = new Process(['bash', 'tests/Unit/Deployment/production.sh'], \base_path());
    $process->mustRun();
    \expect($process->getOutput())->toContain('Production deployment scenarios passed');
});

\test('development and staging remain seed-free', function (): void {
    $makefile = \file_get_contents(\base_path('Makefile'));
    \expect($makefile)->toContain('development: deploy', 'staging: deploy');
    \preg_match('/^deploy:[^\\n]*\\n((?:\\t[^\\n]*\\n)+)/m', $makefile, $matches);
    \expect($matches[1] ?? null)->toBeString()->not->toContain('db:seed', 'artisan up');
});

\test('production migrations never invoke demo seeders', function (): void {
    foreach (\glob(\database_path('migrations/*.php')) ?: [] as $migration) {
        $source = \file_get_contents($migration);
        \expect($source)->toBeString()
            ->not->toContain('Database\\Seeders\\')
            ->not->toContain('db:seed');
    }
});
