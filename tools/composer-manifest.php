<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$mode = $argv[1] ?? 'local';
$series = $argv[2] ?? '';
$target = $root . '/composer.local.json';

if (!in_array($mode, ['local', 'published'], true) || !in_array($series, ['', '7.4', '8.1', '8.2'], true)) {
    fwrite(STDERR, "Usage: php tools/composer-manifest.php [local|published] [7.4|8.1|8.2]\n");
    exit(1);
}

$source = file_get_contents($root . '/composer.json');

if ($source === false) {
    throw new RuntimeException('Cannot read composer.json.');
}

$manifest = json_decode($source, true, flags: JSON_THROW_ON_ERROR);

if ($mode === 'local') {
    $sdk = realpath($argv[3] ?? $root . '/../tiktok-business-sdk');

    if ($sdk === false || !is_file($sdk . '/composer.json')) {
        throw new RuntimeException('Expected an SDK checkout next to the bundle, or as the third argument.');
    }

    $manifest['repositories'] = [[
        'type' => 'path',
        'url' => $sdk,
        'options' => ['versions' => ['besmartand-pro/tiktok-business-sdk' => '0.1.0']],
    ]];
}

if ($series !== '') {
    foreach (['require', 'require-dev'] as $section) {
        foreach (array_keys($manifest[$section]) as $package) {
            if (str_starts_with($package, 'symfony/')) {
                $manifest[$section][$package] = $series . '.*';
            }
        }
    }

    // Keep the kernel's transitive components on the same minor as its direct dependencies.
    $components = ['error-handler', 'event-dispatcher', 'filesystem', 'http-foundation', 'var-dumper', 'var-exporter'];

    foreach ($components as $component) {
        $manifest['require-dev']['symfony/' . $component] = $series . '.*';
    }
}

$json = json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";

if (file_put_contents($target, $json) === false) {
    throw new RuntimeException('Cannot write composer.local.json.');
}
