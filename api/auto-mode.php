<?php

require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/auto_service.php';

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    json_response([
        'config' => auto_read_config(),
        'state' => auto_read_state()
    ]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['error' => 'Method not allowed'], 405);
}

try {
    $input = read_json_input();
    $config = auto_read_config();
    $state = auto_read_state();

    if (array_key_exists('enabled', $input)) {
        $config['enabled'] = (bool)$input['enabled'];
    }
    if (array_key_exists('intervalMin', $input)) {
        $config['interval_min'] = max(5, min(180, (int)$input['intervalMin']));
    }
    if (array_key_exists('includeDemand', $input)) {
        $config['include_demand'] = (bool)$input['includeDemand'];
    }
    if (array_key_exists('demandQueries', $input)) {
        $config['demand_queries'] = trim((string)$input['demandQueries']);
    }
    if (array_key_exists('regions', $input)) {
        $config['regions'] = trim((string)$input['regions']);
    }

    if ($config['enabled']) {
        $forceNow = !empty($input['forceNow']);
        if ($forceNow) {
            $state['next_run_at'] = date('c');
        } elseif ((string)($state['next_run_at'] ?? '') === '') {
            auto_schedule_next($state, (int)$config['interval_min']);
        }
    } else {
        $state['next_run_at'] = '';
        $state['running'] = false;
    }

    auto_write_config($config);
    auto_write_state($state);

    json_response([
        'ok' => true,
        'config' => $config,
        'state' => $state
    ]);
} catch (Throwable $e) {
    json_response(['error' => 'Не удалось сохранить режим автосбора.'], 500);
}
