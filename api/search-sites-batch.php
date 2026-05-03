<?php

require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/storage.php';
require_once __DIR__ . '/../config/search.php';
require_once __DIR__ . '/../config/relevance.php';
@set_time_limit(300);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['error' => 'Method not allowed'], 405);
}

$input = read_json_input();
$queriesRaw = $input['queries'] ?? [];
$citiesRaw = $input['cities'] ?? [];
$useCities = (bool)($input['useCities'] ?? false);
$useCommercialTail = (bool)($input['useCommercialTail'] ?? false);
$searchProfile = (string)($input['searchProfile'] ?? 'fast');
$bingOnly = (bool)($input['bingOnly'] ?? true);
$maxSeconds = (int)($input['maxSeconds'] ?? 90);
$maxSeconds = max(20, min(180, $maxSeconds));
$queryLimit = (int)($input['queryLimit'] ?? 8);
$searchBoost = trim((string)($input['searchBoost'] ?? 'производство поставщик ооо'));
$relevanceFetchBudget = (int)($input['relevanceFetchBudget'] ?? 32);
$relevanceFetchBudget = max(8, min(50, $relevanceFetchBudget));
$relevanceMode = (string)($input['relevanceMode'] ?? 'loose');
if (!in_array($relevanceMode, ['off', 'loose', 'strict'], true)) {
    $relevanceMode = 'loose';
}
$queries = [];
$cities = [];

if (is_string($queriesRaw)) {
    $queries = preg_split('/[\r\n,;]+/', $queriesRaw) ?: [];
} elseif (is_array($queriesRaw)) {
    $queries = $queriesRaw;
}

if (is_string($citiesRaw)) {
    $cities = preg_split('/[\r\n,;]+/', $citiesRaw) ?: [];
} elseif (is_array($citiesRaw)) {
    $cities = $citiesRaw;
}

$queries = array_values(array_filter(array_map(static fn($q) => trim((string)$q), $queries)));
$cities = array_values(array_filter(array_map(static fn($c) => trim((string)$c), $cities)));
if (!$queries) {
    json_response(['error' => 'Укажите хотя бы один запрос.'], 400);
}

$commercialTails = ['цена', 'стоимость', 'заказать', 'под ключ', 'подрядчик'];
$effectiveQueries = [];
foreach ($queries as $query) {
    $effectiveQueries[] = $query;
    if ($useCommercialTail) {
        foreach ($commercialTails as $tail) {
            $effectiveQueries[] = trim($query . ' ' . $tail);
        }
    }
}

if ($useCities && $cities) {
    $cityQueries = [];
    foreach ($effectiveQueries as $query) {
        foreach ($cities as $city) {
            $cityQueries[] = trim($query . ' ' . $city);
        }
    }
    $effectiveQueries = array_merge($effectiveQueries, $cityQueries);
}
$effectiveQueries = array_values(array_unique($effectiveQueries));
$queryLimit = max(3, min(20, $queryLimit));
$effectiveQueries = array_slice($effectiveQueries, 0, $queryLimit);

if (!in_array($searchProfile, ['fast', 'balanced', 'deep'], true)) {
    $searchProfile = 'fast';
}

$saved = storage_read_json('sites.json');
$existing = array_fill_keys($saved, true);
$added = 0;
$skippedIrrelevant = 0;
$resultsByQuery = [];
$batchStarted = microtime(true);
$stoppedEarly = false;
$allUserWords = relevance_words_from_user_queries($queries);
$fetchLeft = $relevanceFetchBudget;

foreach ($effectiveQueries as $query) {
    if ((microtime(true) - $batchStarted) > $maxSeconds) {
        $stoppedEarly = true;
        break;
    }
    $maxResultsPerQuery = $searchProfile === 'deep' ? 40 : 20;
    $qSearch = $searchBoost !== '' ? trim($query . ' ' . $searchBoost) : $query;
    $sites = discover_sites_by_query($qSearch, $maxResultsPerQuery, $searchProfile, $bingOnly);
    $queryAdded = 0;
    $querySkipped = 0;

    foreach ($sites as $site) {
        if (isset($existing[$site])) {
            continue;
        }
        if (!relevance_site_is_ok($site, $query, $allUserWords, $fetchLeft, true, $relevanceMode)) {
            $skippedIrrelevant++;
            $querySkipped++;
            continue;
        }
        $saved[] = $site;
        $existing[$site] = true;
        $added++;
        $queryAdded++;
    }

    $resultsByQuery[] = [
        'query' => $query,
        'qSearch' => $qSearch,
        'found' => count($sites),
        'added' => $queryAdded,
        'skippedIrrelevant' => $querySkipped
    ];
}

storage_write_json('sites.json', array_values(array_unique($saved)));

json_response([
    'ok' => true,
    'inputQueries' => count($queries),
    'effectiveQueries' => count($effectiveQueries),
    'queriesProcessed' => count($resultsByQuery),
    'stoppedEarly' => $stoppedEarly,
    'bingOnly' => $bingOnly,
    'searchProfile' => $searchProfile,
    'queries' => $resultsByQuery,
    'addedTotal' => $added,
    'sitesTotal' => count($saved),
    'skippedIrrelevant' => $skippedIrrelevant,
    'relevanceFetchesLeft' => $fetchLeft,
    'relevanceMode' => $relevanceMode,
    'searchBoost' => $searchBoost
]);
