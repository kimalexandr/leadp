<?php

require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/storage.php';
require_once __DIR__ . '/../config/scraper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    json_response(array('error' => 'Method not allowed'), 405);
}

$onlyPhone = isset($_GET['onlyPhone']) && $_GET['onlyPhone'] === '1';
$newHours = isset($_GET['newHours']) ? (int)$_GET['newHours'] : 0;
$sort = isset($_GET['sort']) ? (string)$_GET['sort'] : 'quality';
$minScore = isset($_GET['minScore']) ? (int)$_GET['minScore'] : 0;
$minScore = max(0, min(100, $minScore));
$newAfterTs = $newHours > 0 ? (time() - ($newHours * 3600)) : 0;

function is_bad_source_host(string $url): bool
{
    $host = (string)(parse_url($url, PHP_URL_HOST) ?? '');
    if ($host === '') {
        return true;
    }
    $host = mb_strtolower($host);
    $blocked = [
        'duckduckgo.com',
        'bing.com',
        'google.com',
        'yandex.ru',
        'yahoo.com',
        'youtube.com',
        'vk.com',
        'facebook.com',
        'instagram.com'
    ];
    foreach ($blocked as $domain) {
        if ($host === $domain || str_ends_with($host, '.' . $domain)) {
            return true;
        }
    }
    return false;
}

function is_valid_name_value(string $name): bool
{
    $name = trim($name);
    if ($name === '' || $name === 'Не указано') {
        return false;
    }
    if (mb_strlen($name) > 80) {
        return false;
    }
    return true;
}

function lead_score($item)
{
    $phone = isset($item['phone']) ? (string)$item['phone'] : '';
    $email = isset($item['email']) ? (string)$item['email'] : '';
    $hasName = isset($item['name']) && is_valid_name_value((string)$item['name']);
    $sourceType = (string)($item['source_type'] ?? '');
    $intentScore = (int)($item['intent_score'] ?? 0);

    $score = 0;
    if ($phone !== '') {
        $score += 50;
    }
    if ($email !== '') {
        $score += 25;
    }
    if ($hasName) {
        $score += 15;
    }
    if ($phone !== '' && $email !== '') {
        $score += 10;
    }

    $createdTs = strtotime(isset($item['created_at']) ? (string)$item['created_at'] : '');
    if ($createdTs && $createdTs >= (time() - 86400)) {
        $score += 10;
    }
    if ($sourceType === 'demand') {
        $score += 12;
    }
    if ($sourceType === 'site' && $phone !== '') {
        $score += 5;
    }
    if ($intentScore > 0) {
        $score += min(20, (int)round($intentScore / 5));
    }

    return min(100, $score);
}

$items = storage_read_json('leads.json');
$cleaned = array();
$seen = array();

foreach ($items as $item) {
    $email = normalize_email_value(isset($item['email']) ? (string)$item['email'] : '');
    $phone = normalize_phone_value(isset($item['phone']) ? (string)$item['phone'] : '');
    $sourceUrl = trim((string)($item['source_url'] ?? ''));
    if ($email === '' && $phone === '') {
        continue;
    }
    if ($sourceUrl === '' || is_bad_source_host($sourceUrl)) {
        continue;
    }
    if ($email !== '' && is_generic_email_value($email) && $phone === '') {
        continue;
    }
    $key = mb_strtolower($email . '|' . $phone);
    if ($key === '|' || isset($seen[$key])) {
        continue;
    }
    $seen[$key] = true;
    $item['email'] = $email;
    $item['phone'] = $phone;
    $item['source_url'] = $sourceUrl;
    $cleaned[] = $item;
}

storage_write_json('leads.json', $cleaned);

$filtered = array();
foreach ($cleaned as $item) {
    $phone = isset($item['phone']) ? (string)$item['phone'] : '';
    if ($onlyPhone && $phone === '') {
        continue;
    }

    if ($newAfterTs > 0) {
        $ts = strtotime(isset($item['created_at']) ? (string)$item['created_at'] : '');
        if (!$ts || $ts < $newAfterTs) {
            continue;
        }
    }

    $item['lead_score'] = lead_score($item);
    if ($item['lead_score'] < $minScore) {
        continue;
    }
    $filtered[] = $item;
}

if ($sort === 'newest') {
    usort($filtered, function ($a, $b) {
        $aDate = isset($a['created_at']) ? (string)$a['created_at'] : '';
        $bDate = isset($b['created_at']) ? (string)$b['created_at'] : '';
        return strcmp($bDate, $aDate);
    });
} else {
    usort($filtered, function ($a, $b) {
        $aScore = isset($a['lead_score']) ? (int)$a['lead_score'] : 0;
        $bScore = isset($b['lead_score']) ? (int)$b['lead_score'] : 0;
        $cmp = 0;
        if ($bScore > $aScore) {
            $cmp = 1;
        } elseif ($bScore < $aScore) {
            $cmp = -1;
        }
        if ($cmp !== 0) {
            return $cmp;
        }
        $aDate = isset($a['created_at']) ? (string)$a['created_at'] : '';
        $bDate = isset($b['created_at']) ? (string)$b['created_at'] : '';
        return strcmp($bDate, $aDate);
    });
}

json_response(array(
    'items' => array_slice($filtered, 0, 2000),
    'applied' => array(
        'onlyPhone' => $onlyPhone,
        'newHours' => $newHours,
        'sort' => $sort,
        'minScore' => $minScore
    )
));
