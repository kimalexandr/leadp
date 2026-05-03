<?php

require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/storage.php';
require_once __DIR__ . '/../config/search.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['error' => 'Method not allowed'], 405);
}

$input = read_json_input();
$query = trim((string)($input['query'] ?? ''));
$searchProfile = (string)($input['searchProfile'] ?? 'balanced');
if ($query === '') {
    json_response(['error' => 'Введите ключевой запрос.'], 400);
}

if (!in_array($searchProfile, ['fast', 'balanced', 'deep'], true)) {
    $searchProfile = 'balanced';
}

$maxResults = $searchProfile === 'deep' ? 70 : 40;
$sites = discover_sites_by_query($query, $maxResults, $searchProfile);
if (!$sites) {
    json_response(['error' => 'Сайты не найдены. Попробуйте уточнить запрос или добавить сайты вручную.'], 404);
}

$saved = storage_read_json('sites.json');
$merged = array_values(array_unique(array_merge($saved, $sites)));
storage_write_json('sites.json', $merged);

json_response(['ok' => true, 'added' => count($sites), 'items' => $merged]);
