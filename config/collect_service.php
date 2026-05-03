<?php

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/storage.php';
require_once __DIR__ . '/scraper.php';

function run_collect(array $input = []): array
{
    $maxTotalSec = (int)($input['maxTotalSec'] ?? 0);
    $maxTotalSec = max(0, min(600, $maxTotalSec));
    if ($maxTotalSec > 0) {
        @set_time_limit($maxTotalSec + 60);
    } else {
        @set_time_limit(300);
    }
    $sites = $input['sites'] ?? [];

    if (is_string($sites)) {
        $sites = split_sites_from_text($sites);
    }

    if (!is_array($sites) || !$sites) {
        $sites = storage_read_json('sites.json');
    }

    $sites = array_values(array_unique(array_filter(array_map(static fn($s) => normalize_url((string)$s), $sites))));
    if (!$sites) {
        throw new RuntimeException('Нет сайтов для сбора.');
    }

    $maxSites = (int)($input['maxSites'] ?? 0);
    if ($maxSites > 0) {
        $sites = array_slice($sites, 0, min(200, $maxSites));
    }

    $runId = date('YmdHis') . '-' . substr(md5((string)microtime(true) . (string)mt_rand()), 0, 8);
    $startedAt = microtime(true);
    $savedLeads = storage_read_json('leads.json');
    $existingKeys = [];
    foreach ($savedLeads as $lead) {
        $existingEmail = normalize_email_value((string)($lead['email'] ?? ''));
        $existingPhone = normalize_phone_value((string)($lead['phone'] ?? ''));
        if ($existingEmail === '' && $existingPhone === '') {
            continue;
        }
        $existingKeys[] = mb_strtolower($existingEmail . '|' . $existingPhone);
    }
    $existingMap = array_fill_keys($existingKeys, true);

    $added = 0;
    $scannedSites = [];
    $sitesWithContacts = 0;
    $truncated = false;
    $deadline = $maxTotalSec > 0 ? microtime(true) + $maxTotalSec : 0.0;
    foreach ($sites as $site) {
        if ($deadline > 0 && microtime(true) > $deadline) {
            $truncated = true;
            break;
        }
        $company = site_to_company_name($site);
        $result = collect_contacts_from_website($site, $company);
        $scannedSites[] = $site;
        if (!empty($result['emails']) || !empty($result['phones'])) {
            $sitesWithContacts++;
        }

        foreach ($result['leads'] as $lead) {
            $email = normalize_email_value((string)($lead['email'] ?? ''));
            $phone = normalize_phone_value((string)($lead['phone'] ?? ''));

            if ($email === '' && $phone === '') {
                continue;
            }
            if ($email !== '' && is_generic_email_value($email, (string)(parse_url($site, PHP_URL_HOST) ?? '')) && $phone === '') {
                continue;
            }

            $lead['email'] = $email;
            $lead['phone'] = $phone;
            if (empty($lead['source_type'])) {
                $lead['source_type'] = 'site';
            }
            $key = mb_strtolower($email . '|' . $phone);
            if (isset($existingMap[$key])) {
                continue;
            }
            $lead['run_id'] = $runId;
            $savedLeads[] = $lead;
            $existingMap[$key] = true;
            $added++;
        }
        storage_write_json('leads.json', $savedLeads);
    }

    $finishedAt = date('c');
    $durationMs = (int)round((microtime(true) - $startedAt) * 1000);
    storage_write_json('meta.json', [
        'last_run_id' => $runId,
        'last_run_at' => $finishedAt,
        'last_run_added' => $added,
        'last_run_sites' => count($scannedSites),
        'last_run_duration_ms' => $durationMs
    ]);

    return [
        'ok' => true,
        'runId' => $runId,
        'finishedAt' => $finishedAt,
        'added' => $added,
        'total' => count($savedLeads),
        'scannedCount' => count($scannedSites),
        'sitesWithContacts' => $sitesWithContacts,
        'sites' => $scannedSites,
        'truncated' => $truncated
    ];
}
