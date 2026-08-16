<?php

define('ABSPATH', __DIR__ . '/');

require dirname(__DIR__) . '/functions/catalogue.php';
require dirname(__DIR__) . '/functions/comparison.php';

function twdam_test_fail($message)
{
    fwrite(STDERR, "FAIL: {$message}\n");
    exit(1);
}

$catalogue = array(
    'paths' => array(
        '2026/08/hero.jpg' => array(
            'asset_id' => 'asset-hero',
            'url' => 'https://prod.example/wp-content/uploads/2026/08/hero.jpg',
            'original_path' => '2026/08/hero.jpg',
        ),
    ),
);
$value = '<img src="https://dev.example/wp-content/uploads/2026/08/hero.jpg?ver=1&amp;x=2"> '
    . '<img src="https://dev.example/wp-content/uploads/2026/08/local.jpg">';
$references = twdam_find_value_references($value, $catalogue, array('https://dev.example/wp-content/uploads'));
if (1 !== count($references['mapped']) || 1 !== count($references['unresolved'])) {
    twdam_test_fail('mapped and unresolved URL references were not classified correctly.');
}
$empty_references = twdam_find_value_references(
    $value,
    array('paths' => array()),
    array('https://dev.example/wp-content/uploads')
);
if (0 !== count($empty_references['mapped']) || 2 !== count($empty_references['unresolved'])) {
    twdam_test_fail('an empty production catalogue did not report local URL references as unresolved.');
}
$replacement_count = 0;
$rewritten = twdam_rewrite_value($value, $catalogue, $replacement_count, array('https://dev.example/wp-content/uploads'));
if (1 !== $replacement_count
    || false === strpos($rewritten, 'https://prod.example/wp-content/uploads/2026/08/hero.jpg?ver=1&amp;x=2')
    || false === strpos($rewritten, 'https://dev.example/wp-content/uploads/2026/08/local.jpg')) {
    twdam_test_fail('deterministic URL rewriting changed the wrong references.');
}

if ('2026/08/hero.jpg' !== twdam_normalize_asset_path('/2026\\08/hero.jpg')
    || '' !== twdam_normalize_asset_path('../wp-config.php')) {
    twdam_test_fail('asset path normalization was unsafe.');
}

echo "PASS: deterministic DAM URL comparison and rewriting.\n";
