const statusEl = document.getElementById('status');
const leadsBody = document.getElementById('leadsBody');
const sitesList = document.getElementById('sitesList');
const lastRunInfo = document.getElementById('lastRunInfo');
const runLogEl = document.getElementById('runLog');
const phonesSummaryEl = document.getElementById('phonesSummary');
const demandLeadsBody = document.getElementById('demandLeadsBody');
const currentTaskTextEl = document.getElementById('currentTaskText');
const stopBtn = document.getElementById('stopBtn');
const refreshBtn = document.getElementById('refreshBtn');
const autoIntervalInput = document.getElementById('autoIntervalInput');
const autoIncludeDemandEl = document.getElementById('autoIncludeDemand');
const autoStartBtn = document.getElementById('autoStartBtn');
const autoStopBtn = document.getElementById('autoStopBtn');
const autoModeInfoEl = document.getElementById('autoModeInfo');
const leadsHintEl = document.getElementById('leadsHint');

let activeTask = null;
let refreshInFlight = false;
let autoEnabled = false;
let autoState = null;
let leadsProgressCap = 0;
let leadsLiveTimer = null;
let leadsTickBusy = false;

function appendRunLog(text) {
  const stamp = new Date().toLocaleTimeString('ru-RU');
  const line = `[${stamp}] ${text}`;
  const current = runLogEl.textContent === 'Лог запуска: ожидание действий...' ? '' : runLogEl.textContent;
  const next = current ? `${line}\n${current}` : line;
  runLogEl.textContent = next.split('\n').slice(0, 12).join('\n');
}

function showStatus(message, type = '') {
  statusEl.textContent = message;
  statusEl.className = `status ${type}`.trim();
}

function fmtDate(v) {
  const date = new Date(v);
  return Number.isNaN(date.getTime()) ? v : date.toLocaleString('ru-RU');
}

function escapeHtml(value) {
  return String(value ?? '')
    .replaceAll('&', '&amp;')
    .replaceAll('<', '&lt;')
    .replaceAll('>', '&gt;')
    .replaceAll('"', '&quot;')
    .replaceAll("'", '&#39;');
}

function hostFromUrl(url) {
  try {
    return new URL(String(url || '')).hostname.replace(/^www\./i, '');
  } catch {
    return String(url || '').trim() || 'Без источника';
  }
}

function getAutoIntervalMin() {
  const value = Number(autoIntervalInput?.value || 20);
  return Math.min(180, Math.max(5, Number.isFinite(value) ? value : 20));
}

function getStartButtons() {
  return [
    document.getElementById('collectBtn'),
    document.querySelector('#sitesForm button[type="submit"]'),
    document.querySelector('#batchSearchForm button[type="submit"]'),
    document.querySelector('#demandSearchForm button[type="submit"]')
  ].filter(Boolean);
}

function updateControlState() {
  const hasTask = Boolean(activeTask);
  getStartButtons().forEach((btn) => {
    btn.disabled = hasTask;
  });

  if (refreshBtn) {
    refreshBtn.disabled = refreshInFlight;
  }
  if (stopBtn) {
    stopBtn.disabled = !hasTask;
  }
  if (currentTaskTextEl) {
    currentTaskTextEl.textContent = hasTask ? activeTask.name : 'Нет активных операций';
  }

  if (autoStartBtn) {
    autoStartBtn.disabled = hasTask || autoEnabled;
  }
  if (autoStopBtn) {
    autoStopBtn.disabled = !autoEnabled;
  }
  if (autoIntervalInput) {
    autoIntervalInput.disabled = autoEnabled;
  }
  if (autoIncludeDemandEl) {
    autoIncludeDemandEl.disabled = autoEnabled;
  }

  if (autoModeInfoEl) {
    const stateRun = autoState?.state?.last_run_at ? ` Последний запуск: ${fmtDate(autoState.state.last_run_at)}.` : '';
    const stateNext = autoState?.state?.next_run_at ? ` Следующий цикл: ${fmtDate(autoState.state.next_run_at)}.` : '';
    const stateErr = autoState?.state?.last_status === 'error' && autoState?.state?.last_error
      ? ` Ошибка: ${autoState.state.last_error}`
      : '';
    const config = autoState?.config;
    const nextText = autoEnabled
      ? `Автосбор включен: каждые ${config?.interval_min ?? '-'} мин${config?.include_demand ? ' + спрос' : ''}.${stateRun}${stateNext}${stateErr}`
      : 'Автосбор выключен.';
    autoModeInfoEl.textContent = nextText;
  }
}

function makeAbortError(message = 'Операция остановлена пользователем.') {
  const error = new Error(message);
  error.name = 'AbortError';
  return error;
}

function isAbortError(error) {
  return Boolean(error && (error.name === 'AbortError' || error.name === 'TimeoutError'));
}

function combineSignals(signals) {
  const valid = signals.filter(Boolean);
  if (!valid.length) {
    return undefined;
  }
  if (valid.length === 1) {
    return valid[0];
  }
  if (typeof AbortSignal !== 'undefined' && typeof AbortSignal.any === 'function') {
    return AbortSignal.any(valid);
  }

  const controller = new AbortController();
  const onAbort = (event) => {
    if (controller.signal.aborted) {
      return;
    }
    const source = event?.target;
    controller.abort(source?.reason);
  };

  valid.forEach((signal) => {
    if (signal.aborted) {
      controller.abort(signal.reason);
    } else {
      signal.addEventListener('abort', onAbort, { once: true });
    }
  });

  return controller.signal;
}

async function apiJson(url, options = {}) {
  const { timeoutMs = 45000, signal, ...fetchOptions } = options;
  const timeoutController = new AbortController();
  const timeout = setTimeout(() => timeoutController.abort(makeAbortError('timeout')), timeoutMs);
  const combinedSignal = combineSignals([timeoutController.signal, signal]);

  try {
    const response = await fetch(url, { ...fetchOptions, signal: combinedSignal });
    const data = await response.json().catch(() => ({}));
    if (!response.ok) {
      throw new Error(data.error || 'Ошибка запроса');
    }
    return data;
  } catch (error) {
    if (signal?.aborted) {
      throw makeAbortError();
    }
    if (isAbortError(error)) {
      const sec = Math.max(1, Math.round(timeoutMs / 1000));
      throw new Error(`Превышено время ожидания (${sec} сек). Нажмите "Остановить", затем "Обновить".`);
    }
    if (error instanceof Error) {
      throw error;
    }
    throw new Error('Сетевая ошибка');
  } finally {
    clearTimeout(timeout);
  }
}

function renderPhonesSummary(items) {
  if (!items.length) {
    phonesSummaryEl.innerHTML = '<div class="phones-empty">Пока нет номеров телефонов. Запустите сбор.</div>';
    return;
  }

  const bySource = new Map();
  items.forEach((item) => {
    const sourceUrl = String(item.source_url || '').trim();
    const source = hostFromUrl(sourceUrl);
    const phone = String(item.phone || '').trim();
    if (!phone) {
      return;
    }
    if (!bySource.has(source)) {
      bySource.set(source, {
        source,
        phones: new Set()
      });
    }
    bySource.get(source).phones.add(phone);
  });

  const groups = Array.from(bySource.values())
    .map((group) => ({
      source: group.source,
      phones: Array.from(group.phones).sort()
    }))
    .sort((a, b) => b.phones.length - a.phones.length)
    .slice(0, 30);

  if (!groups.length) {
    phonesSummaryEl.innerHTML = '<div class="phones-empty">Пока нет номеров телефонов. Запустите сбор.</div>';
    return;
  }

  phonesSummaryEl.innerHTML = groups.map((group) => `
    <article class="phone-source">
      <div class="phone-source-title">${escapeHtml(group.source)}</div>
      <div class="phone-source-meta">Найдено номеров: ${group.phones.length}</div>
      <ol class="phone-list">
        ${group.phones.map((phone) => `<li>${escapeHtml(phone)}</li>`).join('')}
      </ol>
    </article>
  `).join('');
}

function renderDemandLeads(items) {
  if (!items.length) {
    demandLeadsBody.innerHTML = '<tr><td colspan="6">Пока нет данных</td></tr>';
    return;
  }

  demandLeadsBody.innerHTML = items.map((item) => `
    <tr>
      <td>${escapeHtml(item.demand_query || '-')}</td>
      <td>${escapeHtml(item.phone || '')}</td>
      <td>${escapeHtml(item.email || '')}</td>
      <td>${escapeHtml(hostFromUrl(item.source_url || ''))}</td>
      <td>${escapeHtml(item.intent_score ?? '')}</td>
      <td>${escapeHtml(fmtDate(item.created_at || ''))}</td>
    </tr>
  `).join('');
}

function buildLeadsRowsHtml(items) {
  return items
    .map(
      (item) => `
    <tr>
      <td>${escapeHtml(item.name)}</td>
      <td>${escapeHtml(item.phone)}</td>
      <td>${escapeHtml(item.email)}</td>
      <td>${escapeHtml(item.company)}</td>
      <td>${escapeHtml(item.source_url)}</td>
      <td>${escapeHtml(fmtDate(item.created_at || ''))}</td>
    </tr>
  `
    )
    .join('');
}

function leadsListQuery() {
  return new URLSearchParams({ onlyPhone: '0', newHours: '0', sort: 'quality', minScore: '0' });
}

async function loadSites(signal) {
  const data = await apiJson('api/sites.php', { signal, timeoutMs: 30000 });
  const items = Array.isArray(data.items) ? data.items : [];
  sitesList.textContent = items.length ? items.join('\n') : 'Список сайтов пуст.';
}

function stopLeadsLivePoll() {
  if (leadsLiveTimer) {
    clearInterval(leadsLiveTimer);
    leadsLiveTimer = null;
  }
}

function resetLeadsProgressive() {
  leadsProgressCap = 0;
}

/**
 * Пока идёт долгий сбор: опрос `api/leads.php` + расширение «окна» по 5 строк, чтобы список не казался пустым
 * (раньше таблица прятала email-only и minScore&ge;30, а с сервера всё приходило только в конце).
 * @returns {() => void} остановка таймера
 */
function startLeadsLivePoll(signal) {
  stopLeadsLivePoll();
  resetLeadsProgressive();
  if (leadsHintEl) {
    leadsHintEl.textContent = 'Сборка лидов началась — таблица обновляется (по 5 строк, пока идёт загрузка).';
  }
  const tick = async () => {
    if (signal.aborted || leadsTickBusy) {
      return;
    }
    leadsTickBusy = true;
    try {
      const query = leadsListQuery();
      const data = await apiJson(`api/leads.php?${query.toString()}`, { signal, timeoutMs: 35000 });
      await loadStats(signal).catch(() => {});
      const all = Array.isArray(data.items) ? data.items : [];
      if (!all.length) {
        leadsBody.innerHTML =
          '<tr><td colspan="6">Пока пусто — дождитесь, контакты появятся по мере сбора.</td></tr>';
        renderPhonesSummary([]);
        if (leadsHintEl) {
          leadsHintEl.textContent = 'Сборка лидов… первые контакты появятся в таблице ниже.';
        }
        return;
      }
      leadsProgressCap = Math.min(all.length, leadsProgressCap + 5);
      const shown = all.slice(0, leadsProgressCap);
      if (leadsHintEl) {
        leadsHintEl.textContent =
          all.length > shown.length
            ? `Сбор в процессе: показано ${shown.length} из ${all.length} лидов (порция +5; список обновляется).`
            : `Список лидов: ${all.length} записей.`;
      }
      renderPhonesSummary(all);
      leadsBody.innerHTML = buildLeadsRowsHtml(shown);
    } catch (e) {
      if (signal?.aborted || isAbortError(e)) {
        return;
      }
    } finally {
      leadsTickBusy = false;
    }
  };
  void tick();
  leadsLiveTimer = setInterval(tick, 2500);
  return () => {
    stopLeadsLivePoll();
    if (leadsHintEl) {
      leadsHintEl.textContent = '';
    }
  };
}

async function loadLeads(signal) {
  if (leadsHintEl) {
    leadsHintEl.textContent = '';
  }
  const query = leadsListQuery();
  const data = await apiJson(`api/leads.php?${query.toString()}`, { signal, timeoutMs: 45000 });
  const items = Array.isArray(data.items) ? data.items : [];

  if (!items.length) {
    leadsBody.innerHTML = '<tr><td colspan="6">Пока нет данных</td></tr>';
    renderPhonesSummary([]);
    return;
  }

  renderPhonesSummary(items);
  leadsBody.innerHTML = buildLeadsRowsHtml(items);
}

async function loadDemandLeads(signal) {
  const data = await apiJson('api/search-demand.php', { signal, timeoutMs: 45000 });
  const items = Array.isArray(data.items) ? data.items.slice(0, 200) : [];
  renderDemandLeads(items);
}

async function loadStats(signal) {
  const data = await apiJson('api/stats.php', { signal, timeoutMs: 30000 });
  document.getElementById('statSites').textContent = data.sites ?? 0;
  document.getElementById('statLeads').textContent = data.leads ?? 0;
  document.getElementById('statLastAdded').textContent = data.lastRunAdded ?? 0;
  lastRunInfo.textContent = data.lastRunAt
    ? `Последний сбор: ${fmtDate(data.lastRunAt)} | Сайтов: ${data.lastRunSites} | Новых лидов: ${data.lastRunAdded} | Время: ${Math.round((data.lastRunDurationMs || 0) / 1000)} сек.`
    : 'Последний сбор: еще не запускался.';
}

async function refreshAll({ silent = false, signal } = {}) {
  refreshInFlight = true;
  updateControlState();
  try {
    const results = await Promise.allSettled([
      loadStats(signal),
      loadSites(signal),
      loadLeads(signal),
      loadDemandLeads(signal)
    ]);
    const failed = results.filter((item) => item.status === 'rejected');
    if (failed.length && !silent) {
      showStatus(`Обновлено с ошибками: ${failed.length} блок(а).`, 'warn');
      appendRunLog(`Обновление завершено с ошибками: ${failed.length} блок(а).`);
    }
  } finally {
    refreshInFlight = false;
    updateControlState();
  }
}

/**
 * @param {string} [queriesOverride] — если задан, используется вместо поля «Поиск горячих заявок»
 * @param {{ queryLimit?: number }} [options]
 */
async function runDemandSearch(signal, queriesOverride, options = {}) {
  let queries =
    typeof queriesOverride === 'string' && queriesOverride.trim() !== ''
      ? queriesOverride.trim()
      : String(document.getElementById('demandQueriesInput')?.value || '').trim();
  if (!queries) {
    appendRunLog('Поиск спроса: пропуск (пустые запросы).');
    return null;
  }
  const queryLimit = options.queryLimit != null ? options.queryLimit : 20;
  const result = await apiJson('api/search-demand.php', {
    method: 'POST',
    timeoutMs: 180000,
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({
      queries,
      regions: 'Москва\nСанкт-Петербург\nКазань\nЕкатеринбург\nНовосибирск',
      queryLimit
    }),
    signal
  });
  if (result.stoppedByLimit) {
    appendRunLog('Поиск спроса остановлен по лимиту времени для стабильной работы.');
  }
  appendRunLog(`Поиск спроса завершен (+${result.added} лидов).`);
  return result;
}

async function syncAutoModeState({ silent = false } = {}) {
  try {
    const data = await apiJson('api/auto-mode.php', { timeoutMs: 30000 });
    autoState = data;
    autoEnabled = Boolean(data?.config?.enabled);
    if (autoIntervalInput && data?.config?.interval_min) {
      autoIntervalInput.value = String(data.config.interval_min);
    }
    if (autoIncludeDemandEl) {
      autoIncludeDemandEl.checked = data?.config?.include_demand !== false;
    }
    updateControlState();
  } catch (e) {
    if (!silent) {
      appendRunLog(`Ошибка синхронизации автосбора: ${e.message}`);
      showStatus(e.message, 'error');
    }
  }
}

function getAutoDemandQueries() {
  return String(document.getElementById('demandQueriesInput')?.value || '').trim();
}

function getAutoRegions() {
  return 'Москва\nСанкт-Петербург\nКазань\nЕкатеринбург\nНовосибирск';
}

async function stopAutoMode() {
  await apiJson('api/auto-mode.php', {
    method: 'POST',
    timeoutMs: 30000,
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ enabled: false })
  });
  appendRunLog('Автосбор выключен.');
  await syncAutoModeState({ silent: true });
}

async function startAutoMode() {
  const intervalMin = getAutoIntervalMin();
  const includeDemand = Boolean(autoIncludeDemandEl?.checked);
  const demandQueries = getAutoDemandQueries();
  if (includeDemand && !demandQueries) {
    throw new Error('Для автопоиска спроса заполните запросы.');
  }

  await apiJson('api/auto-mode.php', {
    method: 'POST',
    timeoutMs: 30000,
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({
      enabled: true,
      intervalMin,
      includeDemand,
      demandQueries,
      regions: getAutoRegions(),
      forceNow: true
    })
  });
  appendRunLog(`Автосбор включен: каждые ${intervalMin} мин${includeDemand ? ' + спрос' : ''}.`);
  appendRunLog('Автосбор переведен в серверный режим. Для цикла нужен планировщик (cron/Task Scheduler) на api/auto-tick.php.');
  await syncAutoModeState({ silent: true });
}

async function runManagedTask(taskName, runner) {
  if (activeTask) {
    showStatus(`Сначала остановите или дождитесь: ${activeTask.name}`, 'warn');
    return false;
  }

  const controller = new AbortController();
  activeTask = { name: taskName, controller };
  updateControlState();
  appendRunLog(`Старт: ${taskName}`);

  try {
    await runner(controller.signal);
    if (!controller.signal.aborted) {
      appendRunLog(`Готово: ${taskName}`);
    }
    return true;
  } catch (error) {
    if (controller.signal.aborted || isAbortError(error)) {
      appendRunLog(`Остановлено: ${taskName}`);
      showStatus('Операция остановлена.', 'warn');
      return false;
    }
    throw error;
  } finally {
    activeTask = null;
    updateControlState();
  }
}

async function runCollect() {
  await runManagedTask('Сбор лидов по сохраненным сайтам', async (signal) => {
    const endLeadsPoll = startLeadsLivePoll(signal);
    try {
      showStatus('Сборка лидов началась, таблица «Лиды» обновляется (по 5 строк)…', 'warn');
      appendRunLog('Сбор: список лидов пополняется по мере обхода сайтов.');
      const result = await apiJson('api/collect.php', {
        method: 'POST',
        timeoutMs: 180000,
        signal
      });
      showStatus(
        `Сбор завершен. Добавлено лидов: ${result.added}. Сайтов с контактами: ${result.sitesWithContacts}/${result.scannedCount}.`,
        'ok'
      );
    } finally {
      endLeadsPoll();
    }
    await refreshAll({ silent: true, signal });
  }).catch((e) => {
    appendRunLog(`Ошибка сбора: ${e.message}`);
    showStatus(e.message, 'error');
  });
}

document.getElementById('sitesForm').addEventListener('submit', async (event) => {
  event.preventDefault();
  const sites = document.getElementById('sitesInput').value.trim();
  if (!sites) {
    showStatus('Введите хотя бы один сайт.', 'error');
    return;
  }

  await runManagedTask('Сохранение сайтов', async (signal) => {
    await apiJson('api/sites.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ sites }),
      timeoutMs: 45000,
      signal
    });
    event.target.reset();
    await refreshAll({ silent: true, signal });
    showStatus('Сайты сохранены.', 'ok');
  }).catch((e) => {
    appendRunLog(`Ошибка сохранения сайтов: ${e.message}`);
    showStatus(e.message, 'error');
  });
});

document.getElementById('batchSearchForm').addEventListener('submit', async (event) => {
  event.preventDefault();
  const queries = document.getElementById('batchQueriesInput').value.trim();
  if (!queries) {
    showStatus('Введите список запросов.', 'error');
    return;
  }

  await runManagedTask('Поиск сайтов, сбор и заявки по спросу', async (signal) => {
    const endLeadsPoll = startLeadsLivePoll(signal);
    try {
      showStatus('Сборка и подбор лидов: начали. Таблица «Лиды» обновляется в фоне (по 5 записей)…', 'warn');
      appendRunLog('Сборка лидов началась. Список ниже растёт по мере сбора.');
      showStatus('Шаг 1/3: поиск сайтов в поиске (1–2 мин, не закрывайте вкладку)...', 'warn');
      const data = await apiJson('api/search-sites-batch.php', {
      method: 'POST',
      timeoutMs: 240000,
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        queries,
        cities: 'Москва\nСанкт-Петербург',
        useCities: false,
        useCommercialTail: false,
        searchProfile: 'fast',
        bingOnly: true,
        maxSeconds: 120,
        queryLimit: 10,
        searchBoost: 'производство поставщик',
        relevanceFetchBudget: 36,
        relevanceMode: 'loose'
      }),
      signal
    });
    if (data.stoppedEarly) {
      appendRunLog(`Поиск сайтов: лимит времени, обработано запросов: ${data.queriesProcessed || 0}.`);
    }
    if (data.skippedIrrelevant > 0) {
      appendRunLog(`Отсеяно ссылок (жёсткая релевантность/агрегаторы): ${data.skippedIrrelevant}.`);
    }
    appendRunLog(`Поиск сайтов: добавлено ${data.addedTotal} новых площадок.`);
    if ((data.addedTotal ?? 0) === 0) {
      appendRunLog(
        'Если поиск не дал новых сайтов: увеличьте лимит времени или сократите число строк запросов; при необходимости добавьте URL вручную (шаг 1).'
      );
    }
    showStatus('Шаг 2/3: сбор контактов с сайтов (до нескольких минут)...', 'warn');

    const collectResult = await apiJson('api/collect.php', {
      method: 'POST',
      timeoutMs: 300000,
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        maxSites: 35,
        maxTotalSec: 240
      }),
      signal
    });
    const cutMsg = collectResult.truncated ? ' Сбор с сайтов обрезан по времени, запустите «Загрузить лиды» ещё раз.' : '';
    showStatus('Шаг 3/3: поиск горячих заявок по тем же запросам...', 'warn');
      const demandResult = await runDemandSearch(signal, queries, { queryLimit: 12 });
      const dAdded = demandResult && typeof demandResult.added === 'number' ? demandResult.added : 0;
      showStatus(
        `Готово. Сайтов +${data.addedTotal}, лидов с сайтов +${collectResult.added}, заявок по спросу +${dAdded}.${cutMsg}`,
        'ok'
      );
    } finally {
      endLeadsPoll();
    }
    await refreshAll({ silent: true, signal });
  }).catch((e) => {
    appendRunLog(`Ошибка массового запуска: ${e.message}`);
    showStatus(`Не удалось завершить: ${e.message}`, 'error');
  });
});

document.getElementById('demandSearchForm').addEventListener('submit', async (event) => {
  event.preventDefault();
  const queries = document.getElementById('demandQueriesInput').value.trim();
  if (!queries) {
    showStatus('Введите запросы для поиска спроса.', 'error');
    return;
  }

  await runManagedTask('Поиск горячих заявок', async (signal) => {
    showStatus('Идет поиск заявок с телефонами...', 'warn');
    await runDemandSearch(signal);
    await refreshAll({ silent: true, signal });
    showStatus('Поиск спроса завершен.', 'ok');
  }).catch((e) => {
    appendRunLog(`Ошибка поиска спроса: ${e.message}`);
    showStatus(`Не удалось найти спрос: ${e.message}`, 'error');
  });
});

document.getElementById('collectBtn').addEventListener('click', runCollect);

document.getElementById('refreshBtn').addEventListener('click', async () => {
  if (activeTask) {
    showStatus(`Сейчас выполняется: ${activeTask.name}. Можно нажать "Остановить".`, 'warn');
    return;
  }
  appendRunLog('Ручное обновление данных...');
  await refreshAll().then(() => {
    appendRunLog('Обновление завершено.');
    showStatus('Данные обновлены.', 'ok');
  }).catch((e) => {
    appendRunLog(`Ошибка обновления: ${e.message}`);
    showStatus(e.message, 'error');
  });
});

if (stopBtn) {
  stopBtn.addEventListener('click', () => {
    if (!activeTask) {
      return;
    }
    appendRunLog(`Запрошена остановка: ${activeTask.name}`);
    activeTask.controller.abort(makeAbortError());
    showStatus('Останавливаю текущую операцию...', 'warn');
    updateControlState();
  });
}

if (autoStartBtn) {
  autoStartBtn.addEventListener('click', async () => {
    if (activeTask) {
      showStatus(`Сначала завершите текущую операцию: ${activeTask.name}`, 'warn');
      return;
    }
    try {
      await startAutoMode();
      showStatus('Автосбор включен.', 'ok');
    } catch (e) {
      appendRunLog(`Ошибка включения автосбора: ${e.message}`);
      showStatus(e.message, 'error');
    }
  });
}

if (autoStopBtn) {
  autoStopBtn.addEventListener('click', async () => {
    try {
      await stopAutoMode();
      showStatus('Автосбор выключен.', 'warn');
    } catch (e) {
      appendRunLog(`Ошибка выключения автосбора: ${e.message}`);
      showStatus(e.message, 'error');
    }
  });
}

updateControlState();
refreshAll({ silent: true }).catch((e) => {
  appendRunLog(`Ошибка загрузки: ${e.message}`);
  showStatus(e.message, 'error');
});
syncAutoModeState({ silent: true });
