<?php

function fetch_page_html(string $url): string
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
                'Accept-Language: ru-RU,ru;q=0.9',
            ],
        ]);
        $response = curl_exec($ch);
        $error = curl_error($ch);
        curl_close($ch);
        if ($response !== false && $error === '') {
            return (string) $response;
        }
    }

    $context = stream_context_create([
        'http' => [
            'timeout' => 10,
            'header' => "User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64)\r\nAccept-Language: ru-RU,ru\r\n"
        ]
    ]);
    $fallback = @file_get_contents($url, false, $context);
    return $fallback === false ? '' : (string) $fallback;
}

function cleanup_html_for_extract(string $html): string
{
    $text = preg_replace('/<script\b[^>]*>.*?<\/script>/is', "\n", $html) ?? $html;
    $text = preg_replace('/<style\b[^>]*>.*?<\/style>/is', "\n", $text) ?? $text;
    $text = preg_replace('/<noscript\b[^>]*>.*?<\/noscript>/is', "\n", $text) ?? $text;
    $text = preg_replace('/<(br|\/p|\/div|\/li|\/tr|\/h\d)[^>]*>/i', "\n", $text) ?? $text;
    $text = strip_tags($text);
    $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $text = preg_replace('/[ \t]+/u', ' ', $text) ?? $text;
    $text = preg_replace("/\n{2,}/u", "\n", $text) ?? $text;
    return trim($text);
}

function normalize_email_value(string $email): string
{
    $email = mb_strtolower(trim($email));
    $email = trim($email, " \t\n\r\0\x0B.,;:()[]{}<>");
    return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : '';
}

function is_generic_email_local_part(string $local): bool
{
    $local = mb_strtolower(trim($local));
    $generic = [
        'info', 'mail', 'admin', 'support', 'hello', 'contact', 'office',
        'manager', 'managers', 'sales', 'zakaz', 'order', 'service', 'dir',
        'director', 'ceo', 'hr', 'job', 'jobs', 'team', 'noreply', 'no-reply'
    ];
    return in_array($local, $generic, true);
}

function is_generic_email_value(string $email, string $siteHost = ''): bool
{
    $email = normalize_email_value($email);
    if ($email === '') {
        return true;
    }

    $parts = explode('@', $email);
    if (count($parts) !== 2) {
        return true;
    }
    [$local, $domain] = $parts;
    $local = mb_strtolower($local);
    $domain = mb_strtolower($domain);

    if (is_generic_email_local_part($local)) {
        return true;
    }

    if ($siteHost !== '') {
        $siteHost = mb_strtolower(preg_replace('/^www\./i', '', $siteHost) ?? $siteHost);
        $emailHost = preg_replace('/^www\./i', '', $domain) ?? $domain;
        if ($siteHost === $emailHost && is_generic_email_local_part($local)) {
            return true;
        }
    }

    return false;
}

function normalize_phone_value(string $phone): string
{
    $raw = trim($phone);
    if ($raw === '') {
        return '';
    }

    $digits = preg_replace('/\D+/', '', $raw) ?? '';
    if ($digits === '') {
        return '';
    }

    if (strlen($digits) < 10 || strlen($digits) > 12) {
        return '';
    }

    if (preg_match('/(?:0123456789|1234567890|9876543210)/', $digits)) {
        return '';
    }

    if (preg_match('/(\d)\1{6,}/', $digits)) {
        return '';
    }

    if (strlen($digits) === 11 && $digits[0] === '8') {
        $digits = '7' . substr($digits, 1);
    }

    if (strlen($digits) === 11 && $digits[0] === '7') {
        return '+7' . substr($digits, 1);
    }

    if (strlen($digits) === 10) {
        return '+7' . $digits;
    }

    return '+' . $digits;
}

function extract_people_names(string $text): array
{
    $names = [];

    if (preg_match_all('/(?:Контакт|Менеджер|Руководитель|Специалист|Имя|ФИО)\s*[:\-]?\s*([А-ЯЁ][а-яё]+(?:\s+[А-ЯЁ][а-яё]+){1,2})/u', $text, $m1)) {
        $names = array_merge($names, $m1[1]);
    }

    if (preg_match_all('/(?:Contact|Manager|Sales|Specialist|Name)\s*[:\-]?\s*([A-Z][a-z]+(?:\s+[A-Z][a-z]+){1,2})/', $text, $m2)) {
        $names = array_merge($names, $m2[1]);
    }

    $names = array_map(static fn($v) => trim((string)$v), $names);
    $names = array_values(array_filter(array_unique($names), static fn($v) => $v !== ''));
    return array_slice($names, 0, 80);
}

function extract_contacts(string $text, string $siteHost = ''): array
{
    preg_match_all('/[a-zA-Z0-9._%+\-]+@[a-zA-Z0-9.\-]+\.[a-z]{2,}/u', $text, $emails);
    preg_match_all(
        '/(?:(?:\+?7|8)[\s\-]?\(?\d{3}\)?[\s\-]?\d{3}[\s\-]?\d{2}[\s\-]?\d{2})|(?:(?:\+?380|380)\s?\d{2}[\s\-]?\d{3}[\s\-]?\d{2}[\s\-]?\d{2})|(?:\+?\d[\d\-\s\(\)]{7,16}\d)/u',
        $text,
        $phonesRu
    );
    preg_match_all('/(?:\+?\d[\d\-\s\(\)]{8,}\d)/u', $text, $phonesGeneric);
    $rawPhones = array_merge($phonesRu[0] ?? [], $phonesGeneric[0] ?? []);

    $cleanEmails = array_values(array_filter(array_map('normalize_email_value', $emails[0] ?? [])));
    $cleanPhones = array_values(array_filter(array_map('normalize_phone_value', $rawPhones)));
    $cleanEmails = array_values(array_filter($cleanEmails, static fn($e) => !is_generic_email_value($e, $siteHost)));
    $cleanEmails = array_values(array_slice(array_unique($cleanEmails), 0, 40));
    $cleanPhones = array_values(array_slice(array_unique($cleanPhones), 0, 40));
    $names = extract_people_names($text);

    return [
        'emails' => $cleanEmails,
        'phones' => $cleanPhones,
        'names' => $names
    ];
}

function extract_contacts_from_html_raw(string $html, string $siteHost = ''): array
{
    $emails = [];
    $phones = [];
    $names = [];

    if (preg_match_all('/mailto:([^"\'\s\?>]+)/i', $html, $m1)) {
        foreach ($m1[1] as $value) {
            $email = normalize_email_value((string)$value);
            if ($email !== '' && !is_generic_email_value($email, $siteHost)) {
                $emails[] = $email;
            }
        }
    }

    if (preg_match_all('/tel:([^"\'\s<]+)/i', $html, $m2)) {
        foreach ($m2[1] as $value) {
            $phone = normalize_phone_value((string)$value);
            if ($phone !== '') {
                $phones[] = $phone;
            }
        }
    }

    if (preg_match_all('/href="https?:\/\/(?:wa|api)\.whatsapp\.com\/send\?phone=(\d+)/i', $html, $mwa)) {
        foreach ($mwa[1] as $digits) {
            $phone = normalize_phone_value((string)$digits);
            if ($phone !== '') {
                $phones[] = $phone;
            }
        }
    }

    if (preg_match_all('/"email"\s*:\s*"([^"]+)"/i', $html, $m3)) {
        foreach ($m3[1] as $value) {
            $email = normalize_email_value((string)$value);
            if ($email !== '' && !is_generic_email_value($email, $siteHost)) {
                $emails[] = $email;
            }
        }
    }

    if (preg_match_all('/"telephone"\s*:\s*["\']+([^"\'<]+)/i', $html, $m4)) {
        foreach ($m4[1] as $value) {
            $phone = normalize_phone_value((string)$value);
            if ($phone !== '') {
                $phones[] = $phone;
            }
        }
    }

    $text = cleanup_html_for_extract($html);
    $n = extract_people_names($text);
    if ($n) {
        $names = array_merge($names, $n);
    }

    return [
        'emails' => array_values(array_unique($emails)),
        'phones' => array_values(array_unique($phones)),
        'names' => array_values(array_unique($names))
    ];
}

function build_people_leads_from_text(string $companyName, string $website, string $text): array
{
    $leads = [];
    $host = (string)(parse_url($website, PHP_URL_HOST) ?? '');
    $lines = preg_split('/\R+/u', $text) ?: [];
    $chunks = [];

    for ($i = 0; $i < count($lines); $i++) {
        $line = trim((string)$lines[$i]);
        if ($line === '' || mb_strlen($line) < 8) {
            continue;
        }
        $next = trim((string)($lines[$i + 1] ?? ''));
        $chunks[] = $line;
        if ($next !== '') {
            $chunks[] = $line . ' ' . $next;
        }
    }

    $unique = [];
    foreach ($chunks as $chunk) {
        $contacts = extract_contacts($chunk, $host);
        $name = $contacts['names'][0] ?? '';
        $email = $contacts['emails'][0] ?? '';
        $phone = $contacts['phones'][0] ?? '';

        if ($name === '' && ($email === '' || $phone === '')) {
            continue;
        }

        if ($name === '' && $email !== '' && is_generic_email_value($email, $host)) {
            continue;
        }

        $key = mb_strtolower($email . '|' . $phone . '|' . $name);
        if ($key === '||' || isset($unique[$key])) {
            continue;
        }
        $unique[$key] = true;

        $leads[] = [
            'name' => $name !== '' ? $name : 'Не указано',
            'phone' => $phone !== '' ? $phone : '',
            'email' => $email !== '' ? $email : '',
            'company' => $companyName,
            'source_url' => $website,
            'created_at' => date('c'),
            'source_type' => 'site',
        ];
    }

    return $leads;
}

/**
 * Добавляет лиды из агрегированных телефонов/email (шапка/футер), если чанковый парсер их не собрал.
 */
function append_fallback_site_leads(string $website, string $companyName, array $allPhones, array $allEmails, array $existingLeads): array
{
    $host = (string)(parse_url($website, PHP_URL_HOST) ?? '');
    $host = preg_replace('/^www\./i', '', $host) ?? $host;
    $seen = [];
    foreach ($existingLeads as $lead) {
        $p = normalize_phone_value((string)($lead['phone'] ?? ''));
        $e = normalize_email_value((string)($lead['email'] ?? ''));
        $k = mb_strtolower($e . '|' . $p);
        if ($k !== '|') {
            $seen[$k] = true;
        }
    }

    $uniquePhones = [];
    foreach ($allPhones as $raw) {
        $p = normalize_phone_value((string)$raw);
        if ($p !== '' && !isset($uniquePhones[$p])) {
            $uniquePhones[$p] = true;
        }
    }

    $emailsClean = [];
    foreach ($allEmails as $raw) {
        $e = normalize_email_value((string)$raw);
        if ($e !== '') {
            $emailsClean[$e] = true;
        }
    }
    $emailsList = array_keys($emailsClean);

    $out = $existingLeads;
    foreach (array_keys($uniquePhones) as $phone) {
        $email = '';
        foreach ($emailsList as $e) {
            $at = mb_strrpos($e, '@');
            if ($at !== false && $host !== '') {
                $emailDomain = mb_substr($e, $at + 1);
                if (strcasecmp($emailDomain, $host) === 0 || str_ends_with($emailDomain, '.' . $host)) {
                    $email = $e;
                    break;
                }
            }
        }
        if ($email === '' && $emailsList) {
            $email = $emailsList[0];
        }
        $key = mb_strtolower($email . '|' . $phone);
        if ($key === '|' || isset($seen[$key])) {
            continue;
        }
        $seen[$key] = true;
        $out[] = [
            'name' => 'Не указано',
            'phone' => $phone,
            'email' => $email,
            'company' => $companyName,
            'source_url' => $website,
            'created_at' => date('c'),
            'source_type' => 'site',
        ];
    }

    return array_values(array_slice($out, 0, 200));
}

function collect_contacts_from_website(string $website, ?string $companyName = null): array
{
    $website = normalize_url($website);
    $base = parse_url($website);
    if (!$base || empty($base['host'])) {
        return ['emails' => [], 'phones' => [], 'scanned' => []];
    }

    $scheme = $base['scheme'] ?? 'https';
    $host = $base['host'];
    $root = $scheme . '://' . $host;

    $paths = ['/', '/contact', '/contacts', '/about', '/kontakty'];
    $scanned = [];
    $fullText = '';
    $allEmails = [];
    $allPhones = [];
    $allNames = [];
    $allLeads = [];

    foreach ($paths as $path) {
        $url = $root . $path;
        $scanned[] = $url;
        $html = fetch_page_html($url);
        if ($html !== '') {
            $text = cleanup_html_for_extract($html);
            $contacts = extract_contacts($text, $host);
            $rawContacts = extract_contacts_from_html_raw($html, $host);
            $allEmails = array_merge($allEmails, $contacts['emails']);
            $allPhones = array_merge($allPhones, $contacts['phones']);
            $allNames = array_merge($allNames, $contacts['names']);
            $allEmails = array_merge($allEmails, $rawContacts['emails']);
            $allPhones = array_merge($allPhones, $rawContacts['phones']);
            $allNames = array_merge($allNames, $rawContacts['names']);
            $allLeads = array_merge($allLeads, build_people_leads_from_text($companyName ?: site_to_company_name($website), $website, $text));
            $fullText .= "\n" . $text;
        }
    }

    $contacts = extract_contacts($fullText, $host);
    $contacts['emails'] = array_values(array_slice(array_unique(array_merge($contacts['emails'], $allEmails)), 0, 40));
    $contacts['phones'] = array_values(array_slice(array_unique(array_merge($contacts['phones'], $allPhones)), 0, 40));
    $contacts['names'] = array_values(array_slice(array_unique(array_merge($contacts['names'], $allNames)), 0, 80));
    $mergedLeads = append_fallback_site_leads(
        $website,
        $companyName ?: site_to_company_name($website),
        $contacts['phones'],
        $contacts['emails'],
        $allLeads
    );
    $contacts['leads'] = array_values(array_slice($mergedLeads, 0, 200));
    $contacts['scanned'] = $scanned;
    return $contacts;
}
