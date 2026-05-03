<?php

require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/auto_service.php';

if (!in_array($_SERVER['REQUEST_METHOD'], ['GET', 'POST'], true)) {
    json_response(['error' => 'Method not allowed'], 405);
}

$config = auto_read_config();
$state = auto_read_state();

if (!auto_is_due($config, $state)) {
    json_response([
        'ok' => true,
        'skipped' => true,
        'reason' => $config['enabled'] ? 'not_due' : 'disabled',
        'state' => $state
    ]);
}

$lock = auto_lock_handle();
if (!auto_try_lock($lock)) {
    json_response([
        'ok' => true,
        'skipped' => true,
        'reason' => 'already_running',
        'state' => $state
    ]);
}

try {
    $state['running'] = true;
    $state['last_status'] = 'running';
    $state['last_error'] = '';
    $state['last_run_at'] = date('c');
    auto_write_state($state);

    $result = auto_run_cycle($config);

    $state['running'] = false;
    $state['last_status'] = 'ok';
    $state['last_error'] = '';
    $state['last_finish_at'] = date('c');
    $state['last_result'] = $result;
    auto_schedule_next($state, (int)$config['interval_min']);
    auto_write_state($state);

    json_response([
        'ok' => true,
        'skipped' => false,
        'result' => $result,
        'state' => $state
    ]);
} catch (Throwable $e) {
    $state['running'] = false;
    $state['last_status'] = 'error';
    $state['last_error'] = $e->getMessage();
    $state['last_finish_at'] = date('c');
    auto_schedule_next($state, (int)$config['interval_min']);
    auto_write_state($state);

    json_response([
        'ok' => false,
        'error' => $e->getMessage(),
        'state' => $state
    ], 500);
} finally {
    auto_unlock($lock);
}
