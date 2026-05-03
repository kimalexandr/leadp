<?php

require_once __DIR__ . '/helpers.php';

function search_fetch_html(string $url): string
{
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 5,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
            CURLOPT_HTTPHEADER => [
                'Accept: text/html,application/xhtml+xml',
                'Accept-Language: ru-RU,ru;q=0.9,en;q=0.6',
            ],
        ]);
        $body = curl_exec($ch);
        $err = curl_error($ch);
        curl_close($ch);
        if ($body !== false && $err === '' && (string)$body !== '') {
            return (string)$body;
        }
    }

    $context = stream_context_create([
        'http' => [
            'timeout' => 10,
            'header' => "User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64)\r\nAccept-Language: ru-RU,ru\r\n"
        ]
    ]);
    $body = @file_get_contents($url, false, $context);
    if ($body !== false && $body !== '') {
        return (string)$body;
    }

    return '';
}

function decode_search_redirect(string $href): string
{
    $href = html_entity_decode($href, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $trimmed = trim($href);

    if (str_starts_with($trimmed, '//')) {
        return 'https:' . $trimmed;
    }

    if (str_starts_with($trimmed, '/l/?')) {
        parse_str((string)parse_url($trimmed, PHP_URL_QUERY), $q);
        if (!empty($q['uddg'])) {
            return (string)$q['uddg'];
        }
    }

    if (str_starts_with($trimmed, '/url?')) {
        parse_str((string)parse_url($trimmed, PHP_URL_QUERY), $q);
        if (!empty($q['q'])) {
            return (string)$q['q'];
        }
    }

    if (str_contains($trimmed, 'bing.com')) {
        $qstr = (string)parse_url($trimmed, PHP_URL_QUERY);
        if ($qstr !== '') {
            parse_str($qstr, $q);
            if (!empty($q['u'])) {
                $decoded = (string)urldecode((string)$q['u']);
                if (str_starts_with($decoded, 'http://') || str_starts_with($decoded, 'https://')) {
                    return $decoded;
                }
            }
        }
    }

    return $trimmed;
}

function normalize_host_url(string $url): string
{
    $url = normalize_url($url);
    if ($url === '') {
        return '';
    }
    $host = parse_url($url, PHP_URL_HOST);
    if (!$host) {
        return '';
    }

    $host = mb_strtolower((string)$host);
    $blacklist = [
        'duckduckgo.com',
        'bing.com',
        'msn.com',
        'live.com',
        'yandex.ru',
        'google.com',
        'youtube.com',
        'vk.com',
        'facebook.com',
        'instagram.com'
    ];

    foreach ($blacklist as $blocked) {
        if ($host === $blocked || str_ends_with($host, '.' . $blocked)) {
            return '';
        }
    }
    $junk = ['avito', 'youla', 'cian', '2gis', 'dzen', 'pikabu', 'ozon', 'wildberries', 'tutu', 'wikipedia', 'kwork', 'hh.ru', 't.me', 'zen.yandex'];
    foreach ($junk as $j) {
        if (str_contains($host, $j)) {
            return '';
        }
    }

    return 'https://' . preg_replace('/^www\./i', '', $host);
}

function extract_sites_from_html(string $html): array
{
    $candidates = [];

    if (preg_match_all('/href="([^"]+)"/i', $html, $m)) {
        foreach ($m[1] as $href) {
            $decoded = decode_search_redirect((string)$href);
            if (str_starts_with($decoded, 'http://') || str_starts_with($decoded, 'https://')) {
                $candidates[] = $decoded;
            }
        }
    }

    if (preg_match_all('/https?:\/\/[^\s"\'<>]+/i', $html, $m2)) {
        foreach ($m2[0] as $raw) {
            $candidates[] = (string)$raw;
        }
    }

    if (preg_match_all('/data-href="([^"]+)"/i', $html, $m3)) {
        foreach ($m3[1] as $raw) {
            $decoded = decode_search_redirect((string)$raw);
            if (str_starts_with($decoded, 'http://') || str_starts_with($decoded, 'https://')) {
                $candidates[] = $decoded;
            }
        }
    }

    $result = [];
    foreach ($candidates as $candidate) {
        $normalized = normalize_host_url($candidate);
        if ($normalized !== '') {
            $result[] = $normalized;
        }
    }

    return array_values(array_unique($result));
}

function search_source_urls(string $query, string $profile = 'balanced'): array
{
    $encoded = urlencode($query);
    if ($profile === 'fast') {
        return [
            'https://duckduckgo.com/html/?q=' . $encoded . '&kl=ru-ru',
            'https://www.bing.com/search?q=' . $encoded . '&setlang=ru'
        ];
    }

    if ($profile === 'deep') {
        return [
            'https://duckduckgo.com/html/?q=' . $encoded . '&kl=ru-ru',
            'https://duckduckgo.com/html/?q=' . $encoded . '&kl=ru-ru&s=30',
            'https://lite.duckduckgo.com/lite/?q=' . $encoded,
            'https://www.bing.com/search?q=' . $encoded . '&setlang=ru',
            'https://www.bing.com/search?q=' . $encoded . '&setlang=ru&first=11',
            'https://search.yahoo.com/search?p=' . $encoded,
            'https://search.yahoo.com/search?p=' . $encoded . '&b=11'
        ];
    }

    return [
        'https://duckduckgo.com/html/?q=' . $encoded . '&kl=ru-ru',
        'https://lite.duckduckgo.com/lite/?q=' . $encoded,
        'https://www.bing.com/search?q=' . $encoded . '&setlang=ru',
        'https://search.yahoo.com/search?p=' . $encoded
    ];
}

function bing_search_url(string $query): string
{
    return 'https://www.bing.com/search?q=' . urlencode($query) . '&setlang=ru';
}

function discover_sites_by_query(string $query, int $maxResults = 50, string $profile = 'balanced', bool $bingOnly = false): array
{
    $query = trim($query);
    if ($query === '') {
        return [];
    }

    $all = [];
    if ($bingOnly) {
        $html = search_fetch_html(bing_search_url($query));
        if ($html !== '') {
            $all = array_merge($all, extract_sites_from_html($html));
        }
        if ($all === []) {
            $encoded = urlencode($query);
            $html = search_fetch_html('https://duckduckgo.com/html/?q=' . $encoded . '&kl=ru-ru');
            if ($html !== '') {
                $all = array_merge($all, extract_sites_from_html($html));
            }
        }
        return array_slice(array_values(array_unique($all)), 0, max(1, $maxResults));
    }

    foreach (search_source_urls($query, $profile) as $url) {
        $html = search_fetch_html($url);
        if ($html === '') {
            continue;
        }
        $all = array_merge($all, extract_sites_from_html($html));
    }

    return array_slice(array_values(array_unique($all)), 0, max(1, $maxResults));
}
