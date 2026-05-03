<?php

require_once __DIR__ . '/../config/storage.php';
require_once __DIR__ . '/../config/scraper.php';

$rows = storage_read_json('leads.json');
$rows = array_map(static function ($row) {
    $row['email'] = normalize_email_value((string)($row['email'] ?? ''));
    $row['phone'] = normalize_phone_value((string)($row['phone'] ?? ''));
    return $row;
}, $rows);
$rows = array_values(array_filter($rows, static function ($row) {
    return ($row['email'] ?? '') !== '' || ($row['phone'] ?? '') !== '';
}));
$seen = [];
$rows = array_values(array_filter($rows, static function ($row) use (&$seen) {
    $email = (string)($row['email'] ?? '');
    $phone = (string)($row['phone'] ?? '');
    if ($email !== '' && is_generic_email_value($email) && $phone === '') {
        return false;
    }
    $key = mb_strtolower($email . '|' . $phone);
    if ($key === '|' || isset($seen[$key])) {
        return false;
    }
    $seen[$key] = true;
    return true;
}));

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename=leads-export.csv');

$out = fopen('php://output', 'wb');
fwrite($out, "\xEF\xBB\xBF");
fputcsv($out, ['name', 'phone', 'email', 'company', 'source_url', 'created_at'], ';');

foreach ($rows as $row) {
    $phone = (string)($row['phone'] ?? '');
    if ($phone !== '') {
        // Excel keeps long phones as text and does not switch to scientific notation.
        $phone = '="' . str_replace('"', '""', $phone) . '"';
    }

    fputcsv($out, [
        (string)($row['name'] ?? ''),
        $phone,
        (string)($row['email'] ?? ''),
        (string)($row['company'] ?? ''),
        (string)($row['source_url'] ?? ''),
        (string)($row['created_at'] ?? '')
    ], ';');
}

fclose($out);
