<?php

function json_response(array $payload, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

function read_json_input(): array
{
    $raw = file_get_contents('php://input');
    if (!$raw) {
        return [];
    }

    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

function normalize_url(string $website): string
{
    $website = trim($website);
    if ($website === '') {
        return '';
    }

    if (!preg_match('/^https?:\/\//i', $website)) {
        $website = 'https://' . $website;
    }

    return $website;
}

function split_sites_from_text(string $text): array
{
    $parts = preg_split('/[\r\n,;]+/', $text);
    $result = [];

    foreach ($parts as $part) {
        $item = normalize_url((string)$part);
        if ($item !== '') {
            $result[] = $item;
        }
    }

    return array_values(array_unique($result));
}

function site_to_company_name(string $site): string
{
    $host = parse_url($site, PHP_URL_HOST);
    if (!$host) {
        return $site;
    }
    return preg_replace('/^www\./i', '', $host);
}
