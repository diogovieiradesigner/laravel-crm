<?php

$stylesheet = '';
foreach (['dark-theme.css', 'pipeline.css', 'pescalead-brand/brand.css'] as $file) {
    $part = file_get_contents(__DIR__.'/'.$file);
    if ($part === false) {
        throw new RuntimeException("The Krayin stylesheet {$file} could not be read.");
    }
    $stylesheet .= $part."\n";
}

$asset = 'admin/dark-theme-'.substr(hash('sha256', $stylesheet), 0, 12).'.css';
$link = '    <link rel="stylesheet" href="{{ asset(\''.$asset.'\') }}">'."\n";
if (file_put_contents('public/'.$asset, $stylesheet) === false) {
    throw new RuntimeException('The Krayin dark theme could not be installed.');
}
foreach (['index', 'anonymous'] as $name) {
    $layout = 'packages/Webkul/Admin/src/Resources/views/components/layouts/'.$name.'.blade.php';
    $template = file_get_contents($layout);
    if ($template === false || substr_count($template, '</head>') !== 1 ||
        file_put_contents($layout, str_replace('</head>', $link.'</head>', $template)) === false) {
        throw new RuntimeException("The Krayin {$name} layout could not load the theme.");
    }
}
