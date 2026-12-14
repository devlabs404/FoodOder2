<?php
declare(strict_types=1);
require_once __DIR__ . '/../app/Views/asset-version.php';

header('Content-Type: application/manifest+json; charset=utf-8');
header('Cache-Control: no-cache');

echo json_encode([
    'id' => './',
    'name' => 'พันวา House',
    'short_name' => 'พันวา House',
    'description' => 'สั่งอาหารพันวา House',
    'lang' => 'th',
    'dir' => 'ltr',
    'start_url' => './',
    'scope' => './',
    'display' => 'standalone',
    'background_color' => '#ffffff',
    'theme_color' => '#fb784c',
    'icons' => [
        ['src' => 'assets/images/pwa-192.png?v=' . assetVersion('assets/images/pwa-192.png'), 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
        ['src' => 'assets/images/pwa-512.png?v=' . assetVersion('assets/images/pwa-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
        ['src' => 'assets/images/pwa-maskable-512.png?v=' . assetVersion('assets/images/pwa-maskable-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
    ],
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
