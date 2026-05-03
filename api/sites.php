<?php

require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/storage.php';

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    json_response(['items' => storage_read_json('sites.json')]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input = read_json_input();
    $sitesRaw = $input['sites'] ?? [];
    $sites = [];

    if (is_array($sitesRaw)) {
        foreach ($sitesRaw as $site) {
            $normalized = normalize_url((string)$site);
            if ($normalized !== '') {
                $sites[] = $normalized;
            }
        }
    } elseif (is_string($sitesRaw)) {
        $sites = split_sites_from_text($sitesRaw);
    }

    if (!$sites) {
        json_response(['error' => 'Добавьте хотя бы один сайт.'], 400);
    }

    $saved = storage_read_json('sites.json');
    $merged = array_values(array_unique(array_merge($saved, $sites)));
    storage_write_json('sites.json', $merged);

    json_response(['ok' => true, 'items' => $merged]);
}

json_response(['error' => 'Method not allowed'], 405);
