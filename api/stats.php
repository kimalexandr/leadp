<?php

require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/storage.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    json_response(['error' => 'Method not allowed'], 405);
}

$sites = storage_read_json('sites.json');
$leads = storage_read_json('leads.json');
$meta = storage_read_json('meta.json');

json_response([
    'sites' => count($sites),
    'leads' => count($leads),
    'lastRunId' => (string)($meta['last_run_id'] ?? ''),
    'lastRunAt' => (string)($meta['last_run_at'] ?? ''),
    'lastRunAdded' => (int)($meta['last_run_added'] ?? 0),
    'lastRunSites' => (int)($meta['last_run_sites'] ?? 0),
    'lastRunDurationMs' => (int)($meta['last_run_duration_ms'] ?? 0)
]);
