<?php

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/storage.php';
require_once __DIR__ . '/search.php';
require_once __DIR__ . '/scraper.php';

function demand_parse_lines($value): array
{
    if (is_string($value)) {
        $parts = preg_split('/[\r\n,;]+/', $value) ?: [];
        return array_values(array_filter(array_map(static fn($x) => trim((string)$x), $parts)));
    }
    if (is_array($value)) {
        return array_values(array_filter(array_map(static fn($x) => trim((string)$x), $value)));
    }
    return [];
}

function demand_extract_urls_from_search_html(string $html): array
{
    $candidates = [];
    if (preg_match_all('/href="([^"]+)"/i', $html, $m1)) {
        foreach ($m1[1] as $href) {
            $decoded = decode_search_redirect((string)$href);
            if (str_starts_with($decoded, 'http://') || str_starts_with($decoded, 'https://')) {
                $candidates[] = trim($decoded);
            }
        }
    }
    if (preg_match_all('/https?:\/\/[^\s"\'<>]+/i', $html, $m2)) {
        foreach ($m2[0] as $url) {
            $candidates[] = trim((string)$url);
        }
    }

    $blockedHosts = [
        'duckduckgo.com',
        'bing.com',
        'yandex.ru',
        'google.com',
        'yahoo.com',
        'youtube.com',
        'vk.com',
        'facebook.com',
        'instagram.com',
        't.me'
    ];
    $result = [];
    foreach ($candidates as $candidate) {
        $host = parse_url($candidate, PHP_URL_HOST);
        if (!$host) {
            continue;
        }
        $host = mb_strtolower((string)$host);
        $isBlocked = false;
        foreach ($blockedHosts as $blocked) {
            if ($host === $blocked || str_ends_with($host, '.' . $blocked)) {
                $isBlocked = true;
                break;
            }
        }
        if ($isBlocked) {
            continue;
        }
        $result[] = $candidate;
    }
    return array_values(array_unique($result));
}

function demand_intent_score(string $text, string $query): int
{
    $text = mb_strtolower($text);
    $query = mb_strtolower(trim($query));
    $score = 0;

    $markers = [
        'ищу' => 25,
        'нужен' => 25,
        'нужно' => 20,
        'требуется' => 25,
        'закажу' => 20,
        'заказ' => 15,
        'срочно' => 15,
        'кто сделает' => 20,
        'цена' => 10,
        'стоимость' => 10
    ];
    foreach ($markers as $needle => $points) {
        if (str_contains($text, $needle)) {
            $score += $points;
        }
    }

    if ($query !== '' && str_contains($text, $query)) {
        $score += 25;
    }

    return min(100, $score);
}

function demand_is_noise_text(string $text): bool
{
    $t = mb_strtolower($text);
    $noise = [
        'ваканси',
        'резюме',
        'поиск работы',
        'работодатель',
        'hh.ru',
        'superjob',
        'должностные обязанности'
    ];
    foreach ($noise as $needle) {
        if (str_contains($t, $needle)) {
            return true;
        }
    }
    return false;
}

function demand_list(): array
{
    $items = storage_read_json('demand_leads.json');
    usort($items, static function ($a, $b) {
        $aIntent = (int)($a['intent_score'] ?? 0);
        $bIntent = (int)($b['intent_score'] ?? 0);
        if ($bIntent !== $aIntent) {
            return $bIntent <=> $aIntent;
        }
        return strcmp((string)($b['created_at'] ?? ''), (string)($a['created_at'] ?? ''));
    });
    return array_slice($items, 0, 500);
}

function run_demand_search(array $input): array
{
    @set_time_limit(300);
    $queries = demand_parse_lines($input['queries'] ?? '');
    if (!$queries) {
        throw new RuntimeException('Укажите хотя бы один запрос по спросу.');
    }

    $regions = demand_parse_lines($input['regions'] ?? "Москва\nСанкт-Петербург\nКазань\nЕкатеринбург");
    $queryLimit = (int)($input['queryLimit'] ?? 20);
    $queryLimit = max(5, min(60, $queryLimit));
    $queries = array_slice(array_values(array_unique($queries)), 0, $queryLimit);

    $intentTails = ['ищу', 'нужен', 'требуется', 'срочно', 'заказать'];
    $effectiveQueries = [];
    foreach ($queries as $query) {
        $effectiveQueries[] = $query;
        foreach ($intentTails as $tail) {
            $effectiveQueries[] = trim($tail . ' ' . $query);
        }
        foreach ($regions as $region) {
            $effectiveQueries[] = trim('ищу ' . $query . ' ' . $region);
        }
    }
    $effectiveQueries = array_slice(array_values(array_unique($effectiveQueries)), 0, 80);

    $urlToQuery = [];
    foreach ($effectiveQueries as $q) {
        foreach (search_source_urls($q, 'fast') as $searchUrl) {
            $html = search_fetch_html($searchUrl);
            if ($html === '') {
                continue;
            }
            $urls = array_slice(demand_extract_urls_from_search_html($html), 0, 10);
            foreach ($urls as $url) {
                if (!isset($urlToQuery[$url])) {
                    $urlToQuery[$url] = $q;
                }
            }
        }
    }

    $candidates = array_slice(array_keys($urlToQuery), 0, 90);
    $savedLeads = storage_read_json('leads.json');
    $existingKeys = [];
    foreach ($savedLeads as $lead) {
        $email = normalize_email_value((string)($lead['email'] ?? ''));
        $phone = normalize_phone_value((string)($lead['phone'] ?? ''));
        if ($email === '' && $phone === '') {
            continue;
        }
        $existingKeys[mb_strtolower($email . '|' . $phone)] = true;
    }

    $savedDemand = storage_read_json('demand_leads.json');
    $demandSeen = [];
    foreach ($savedDemand as $item) {
        $key = mb_strtolower(
            normalize_phone_value((string)($item['phone'] ?? '')) . '|' .
            normalize_email_value((string)($item['email'] ?? '')) . '|' .
            (string)($item['source_url'] ?? '')
        );
        if ($key !== '||') {
            $demandSeen[$key] = true;
        }
    }

    $added = 0;
    $scanned = 0;
    $timeLimitSec = 120;
    $startedAt = microtime(true);
    $stoppedByLimit = false;
    foreach ($candidates as $url) {
        if ((microtime(true) - $startedAt) > $timeLimitSec) {
            $stoppedByLimit = true;
            break;
        }
        $scanned++;
        $html = fetch_page_html($url);
        if ($html === '') {
            continue;
        }
        $host = (string)(parse_url($url, PHP_URL_HOST) ?? '');
        $text = cleanup_html_for_extract($html);
        if ($text === '' || demand_is_noise_text($text)) {
            continue;
        }

        $contacts = extract_contacts($text, $host);
        $rawContacts = extract_contacts_from_html_raw($html, $host);
        $phones = array_values(array_slice(array_unique(array_merge($contacts['phones'], $rawContacts['phones'])), 0, 3));
        $emails = array_values(array_slice(array_unique(array_merge($contacts['emails'], $rawContacts['emails'])), 0, 2));
        if (!$phones && !$emails) {
            continue;
        }

        $demandQuery = (string)($urlToQuery[$url] ?? '');
        $intent = demand_intent_score($text, $demandQuery);
        if ($intent < 35) {
            continue;
        }

        $name = (string)($contacts['names'][0] ?? $rawContacts['names'][0] ?? 'Не указано');
        $company = site_to_company_name($url);
        $textPreview = mb_substr(preg_replace('/\s+/u', ' ', $text) ?? $text, 0, 220);

        foreach ($phones as $rawPhone) {
            $phone = normalize_phone_value((string)$rawPhone);
            $email = normalize_email_value((string)($emails[0] ?? ''));
            if ($phone === '') {
                continue;
            }
            $leadKey = mb_strtolower($email . '|' . $phone);
            if ($leadKey === '|' || isset($existingKeys[$leadKey])) {
                continue;
            }

            $lead = [
                'name' => $name,
                'phone' => $phone,
                'email' => $email,
                'company' => $company,
                'source_url' => $url,
                'created_at' => date('c'),
                'source_type' => 'demand',
                'intent_score' => $intent,
                'demand_query' => $demandQuery,
                'demand_preview' => $textPreview
            ];

            $savedLeads[] = $lead;
            $existingKeys[$leadKey] = true;
            $added++;

            $demandKey = mb_strtolower($phone . '|' . $email . '|' . $url);
            if ($demandKey !== '||' && !isset($demandSeen[$demandKey])) {
                $savedDemand[] = $lead;
                $demandSeen[$demandKey] = true;
            }
        }
    }

    storage_write_json('leads.json', $savedLeads);
    storage_write_json('demand_leads.json', $savedDemand);

    return [
        'ok' => true,
        'inputQueries' => count($queries),
        'effectiveQueries' => count($effectiveQueries),
        'candidates' => count($candidates),
        'scanned' => $scanned,
        'added' => $added,
        'stoppedByLimit' => $stoppedByLimit
    ];
}
