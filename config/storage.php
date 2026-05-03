<?php

function storage_path(string $file): string
{
    return __DIR__ . '/../storage/' . $file;
}

function storage_read_json(string $file): array
{
    $path = storage_path($file);
    if (!is_file($path)) {
        return [];
    }

    $raw = file_get_contents($path);
    if ($raw === false || $raw === '') {
        return [];
    }

    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

function storage_write_json(string $file, array $data): void
{
    $path = storage_path($file);
    file_put_contents($path, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX);
}
