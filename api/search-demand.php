<?php

require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/demand_service.php';

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    json_response([
        'items' => demand_list()
    ]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['error' => 'Method not allowed'], 405);
}

try {
    $input = read_json_input();
    $result = run_demand_search($input);
    json_response($result);
} catch (RuntimeException $e) {
    json_response(['error' => $e->getMessage()], 400);
} catch (Throwable $e) {
    json_response(['error' => 'Не удалось выполнить поиск спроса.'], 500);
}
