<?php

const BRAND = __DIR__.'/pescalead-brand/';
const ADMIN_BUILD = 'public/admin/build/';
const ADMIN_VIEWS = 'packages/Webkul/Admin/src/Resources/views/';

function copyBrandFile(string $filename, string $destination): void
{
    if (! copy(BRAND.$filename, $destination)) {
        throw new RuntimeException("Could not install the Pesca Lead asset {$filename}.");
    }
}

$manifestFile = ADMIN_BUILD.'manifest.json';
$manifest = json_decode(file_get_contents($manifestFile), true, flags: JSON_THROW_ON_ERROR);
$images = [
    'logo.svg' => 'wordmark-light.svg',
    'dark-logo.svg' => 'wordmark-dark.svg',
    'mobile-light-logo.svg' => 'mark.svg',
    'mobile-dark-logo.svg' => 'mark.svg',
    'favicon.ico' => 'favicon.ico',
];
foreach ($images as $original => $brand) {
    $entry = 'src/Resources/assets/images/'.$original;
    if (! isset($manifest[$entry]['file'])) {
        throw new RuntimeException("The Krayin Vite asset {$entry} no longer exists.");
    }

    $extension = pathinfo($brand, PATHINFO_EXTENSION);
    $hash = substr(hash_file('sha256', BRAND.$brand), 0, 12);
    $output = 'assets/pescalead-'.pathinfo($brand, PATHINFO_FILENAME).'-'.$hash.'.'.$extension;
    copyBrandFile($brand, ADMIN_BUILD.$output);
    $manifest[$entry]['file'] = $output;
}
file_put_contents($manifestFile, json_encode($manifest, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

mkdir(ADMIN_VIEWS.'components/branding', recursive: true);
copyBrandFile('wordmark.blade.php', ADMIN_VIEWS.'components/branding/wordmark.blade.php');

$public = 'public/pescalead-app/';
mkdir($public, recursive: true);
foreach (['manifest.webmanifest', 'icon-180.png', 'icon-192.png', 'icon-512.png'] as $file) {
    copyBrandFile($file, $public.$file);
}

$metadata = <<<'HTML'
    <link rel="manifest" href="{{ asset('pescalead-app/manifest.webmanifest') }}">
    <link rel="apple-touch-icon" href="{{ asset('pescalead-app/icon-180.png') }}">
    <meta name="application-name" content="Pesca Lead CRM">
    <meta name="apple-mobile-web-app-title" content="Pesca Lead CRM">
    <meta name="theme-color" content="#111111">

HTML;
foreach (['index', 'anonymous'] as $layout) {
    $file = ADMIN_VIEWS.'components/layouts/'.$layout.'.blade.php';
    $template = file_get_contents($file);
    if ($template === false || substr_count($template, '</head>') !== 1) {
        throw new RuntimeException("The Krayin {$layout} layout no longer has the expected head element.");
    }
    file_put_contents($file, str_replace('</head>', $metadata.'</head>', $template));
}
