<?php

require_once __DIR__ . '/scraper.php';

/**
 * Сайты, которые не являются B2B-заказчиком/подрядчиком (каталоги, маркетплейсы, соцсети).
 */
function relevance_junk_in_host(string $host): bool
{
    $host = mb_strtolower($host);
    $bad = [
        'avito', 'youla', 'cian', '2gis', 'dzen', 'pikabu', 'ozon', 'wildberries', 'tutu',
        'wikipedia', 'aliexpress', 'pinterest', 'domclick', 'joomla', 'blogspot', 'tilda',
        'profi.ru', 'proffi', 'fl.ru', 'kwork', 'upwork', 'fiverr', 'hh.ru', 'headhunter',
        'yandex', 'ya.ru', 'google', 'bing', 'facebook', 'vk.com', 'ok.ru', 't.me', 'telegra',
        'rutube', 'youtube', 'lenta', 'e1.ru', 'klerk',
        'livejournal', 'turbopages', 'zen.yandex', 'quora', 'reddit', 'twitter', 'pikabu',
    ];
    foreach ($bad as $b) {
        if ($b !== '' && str_contains($host, $b)) {
            return true;
        }
    }
    return false;
}

/**
 * @return list<string>
 */
function relevance_niche_keywords(): array
{
    return [
        'ангар', 'склад', 'навес', 'металлоконструк', 'сэндвич', 'каркас', 'бвс', 'оцинк',
        'быстровозв', 'змк', 'нгк', 'zmk', 'hangar', 'angar', 'стальн', 'профнаст', 'тент', 'bmk',
    ];
}

/**
 * @param list<string> $userQueries
 * @return list<string>
 */
function relevance_words_from_user_queries(array $userQueries): array
{
    $out = [];
    foreach ($userQueries as $q) {
        $q = mb_strtolower((string)$q);
        if (preg_match_all('/[а-яёa-z0-9]{3,12}/u', $q, $m)) {
            foreach ($m[0] as $w) {
                $w = (string)$w;
                if (mb_strlen($w) < 3) {
                    continue;
                }
                $out[] = $w;
            }
        }
    }
    return array_values(array_unique($out));
}

/**
 * @param list<string> $terms
 */
function relevance_count_hits(string $hay, array $terms): int
{
    $hay = mb_strtolower($hay);
    $hits = 0;
    foreach ($terms as $t) {
        $t = mb_strtolower($t);
        if ($t === '' || mb_strlen($t) < 3) {
            continue;
        }
        if (str_contains($hay, $t)) {
            $hits++;
        }
    }
    return $hits;
}

/**
 * @param int $fetchLeft изменяемый бюджет HTTP на проверку главной (чтобы не «выйти в минус»).
 * @param string $relevanceMode `off` и `loose` — оставлять сайты, если домен не из списка мусорных/форумов; не ходит на
 *        главную за текстом. `strict` — дополнительно сверяет URL и (бюджет) текст главной с вашей тематикой.
 */
function relevance_site_is_ok(
    string $siteRootUrl,
    string $contextQuery,
    array $allUserTerms,
    int &$fetchLeft,
    bool $allowFetch = true,
    string $relevanceMode = 'loose'
): bool {
    $url = $siteRootUrl;
    $host = (string)parse_url($url, PHP_URL_HOST);
    if ($host === '') {
        return false;
    }
    if (relevance_junk_in_host($host)) {
        return false;
    }

    $path = (string)parse_url($url, PHP_URL_PATH);
    $urlBlob = mb_strtolower($host . ' ' . $path);
    if (str_contains($urlBlob, 'forum') || (str_contains($urlBlob, 'blog') && str_contains($urlBlob, 'livejournal'))) {
        return false;
    }

    $mode = in_array($relevanceMode, ['off', 'loose', 'strict'], true) ? $relevanceMode : 'loose';
    if ($mode === 'off' || $mode === 'loose') {
        return true;
    }

    $niche = relevance_niche_keywords();
    $userHits = relevance_count_hits($urlBlob, $allUserTerms);
    $nicheHitsUrl = relevance_count_hits($urlBlob, $niche);
    if ($userHits >= 1 || $nicheHitsUrl >= 1) {
        return true;
    }

    if (!$allowFetch || $fetchLeft <= 0) {
        return false;
    }

    $html = fetch_page_html($url);
    $fetchLeft--;
    if ($html === '') {
        return false;
    }

    $text = mb_substr(cleanup_html_for_extract($html), 0, 12000);
    $t = $text;
    $tLower = mb_strtolower($t);
    if ($contextQuery !== '') {
        $ctx = mb_strtolower($contextQuery);
        if (str_contains($tLower, $ctx)) {
            return true;
        }
    }
    if (relevance_count_hits($t, $niche) >= 1) {
        return true;
    }
    if (relevance_count_hits($t, $allUserTerms) >= 1) {
        return true;
    }
    if (relevance_count_hits($t, relevance_words_from_user_queries([$contextQuery])) >= 1) {
        return true;
    }
    return false;
}
