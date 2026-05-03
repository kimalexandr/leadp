<?php

require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/collect_service.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['error' => 'Method not allowed'], 405);
}

try {
    $input = read_json_input();
    $result = run_collect($input);
    json_response($result);
} catch (RuntimeException $e) {
    json_response(['error' => $e->getMessage()], 400);
} catch (Throwable $e) {
    json_response(['error' => 'Не удалось выполнить сбор.'], 500);
}
