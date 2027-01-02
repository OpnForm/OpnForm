<?php

declare(strict_types=1);

use Symfony\Component\Finder\Finder;
use Symfony\Component\Process\Process;
use Tests\Lint\NativeDeclarations;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

// Run each scoped Pint configuration independently of the default PSR-12 pass.
foreach (glob(__DIR__ . '/pint/*.json') as $config) {
    $process = new Process([PHP_BINARY, 'vendor/bin/pint', '--test', "--config={$config}"]);
    $process->setTimeout(null);
    if ($process->run() !== 0) {
        fwrite(STDERR, basename($config) . PHP_EOL . $process->getOutput() . $process->getErrorOutput());
        exit(1);
    }
}

$lint = new NativeDeclarations();
foreach (Finder::create()->files()->name('*.php')->in(['app', 'database', 'routes', 'tests']) as $file) {
    $lint->inspect($file->getPathname(), $file->getContents());
}

$errors = $lint->errors();
foreach ($errors as $error) {
    fwrite(STDERR, $error . PHP_EOL);
}
exit($errors ? 1 : 0);
