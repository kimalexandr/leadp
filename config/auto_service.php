<?php

require_once __DIR__ . '/storage.php';
require_once __DIR__ . '/collect_service.php';
require_once __DIR__ . '/demand_service.php';

function auto_default_config(): array
{
    return [
        'enabled' => false,
        'interval_min' => 20,
        'include_demand' => true,
        'demand_queries' => "монтаж ангара\nстроительство ангара\nангар под ключ\nбыстровозводимый ангар\nизготовление ангара",
        'regions' => "Москва\nСанкт-Петербург\nКазань\nЕкатеринбург\nНовосибирск",
        'updated_at' => date('c')
    ];
}

function auto_default_state(): array
{
    return [
        'running' => false,
        'last_run_at' => '',
        'last_finish_at' => '',
        'last_status' => 'idle',
        'last_error' => '',
        'last_result' => [],
        'next_run_at' => ''
    ];
}

function auto_read_config(): array
{
    $data = storage_read_json('auto_config.json');
    $merged = array_merge(auto_default_config(), is_array($data) ? $data : []);
    $merged['interval_min'] = max(5, min(180, (int)($merged['interval_min'] ?? 20)));
    $merged['enabled'] = (bool)($merged['enabled'] ?? false);
    $merged['include_demand'] = (bool)($merged['include_demand'] ?? true);
    $merged['demand_queries'] = (string)($merged['demand_queries'] ?? '');
    $merged['regions'] = (string)($merged['regions'] ?? '');
    return $merged;
}

function auto_write_config(array $config): void
{
    $config['updated_at'] = date('c');
    storage_write_json('auto_config.json', $config);
}

function auto_read_state(): array
{
    $data = storage_read_json('auto_state.json');
    return array_merge(auto_default_state(), is_array($data) ? $data : []);
}

function auto_write_state(array $state): void
{
    storage_write_json('auto_state.json', $state);
}

function auto_lock_handle()
{
    $path = storage_path('auto.lock');
    $handle = fopen($path, 'c+');
    if (!$handle) {
        throw new RuntimeException('Не удалось открыть lock-файл автосбора.');
    }
    return $handle;
}

function auto_try_lock($handle): bool
{
    return flock($handle, LOCK_EX | LOCK_NB);
}

function auto_unlock($handle): void
{
    flock($handle, LOCK_UN);
    fclose($handle);
}

function auto_schedule_next(array &$state, int $intervalMin): void
{
    $state['next_run_at'] = date('c', time() + ($intervalMin * 60));
}

function auto_is_due(array $config, array $state): bool
{
    if (empty($config['enabled'])) {
        return false;
    }
    $next = (string)($state['next_run_at'] ?? '');
    if ($next === '') {
        return true;
    }
    $nextTs = strtotime($next);
    if (!$nextTs) {
        return true;
    }
    return $nextTs <= time();
}

function auto_run_cycle(array $config): array
{
    $result = [
        'collect' => run_collect([]),
        'demand' => null
    ];

    if (!empty($config['include_demand'])) {
        $result['demand'] = run_demand_search([
            'queries' => (string)($config['demand_queries'] ?? ''),
            'regions' => (string)($config['regions'] ?? ''),
            'queryLimit' => 20
        ]);
    }

    return $result;
}

