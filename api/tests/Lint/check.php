<?php

declare(strict_types=1);

use Symfony\Component\Finder\Finder;
use Tests\Lint\NativeDeclarations;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

$lint = new NativeDeclarations();
foreach (Finder::create()->files()->name('*.php')->in(['app', 'database', 'routes', 'tests']) as $file) {
    $lint->inspect($file->getPathname(), $file->getContents());
}

$errors = $lint->errors();
foreach ($errors as $error) {
    fwrite(STDERR, $error . PHP_EOL);
}
exit($errors ? 1 : 0);
