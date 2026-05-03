const LS_SITES = 'lead_dmp_sites';
const LS_LEADS = 'lead_dmp_leads';

const statusEl = document.getElementById('status');
const leadsBody = document.getElementById('leadsBody');
const sitesList = document.getElementById('sitesList');

function showStatus(message, type = '') {
    statusEl.textContent = message;
    statusEl.className = `status ${type}`.trim();
}

function normalizeUrl(site) {
    const value = String(site || '').trim();
    if (!value) return '';
    if (/^https?:\/\//i.test(value)) return value;
    return `https://${value}`;
}

function domainFromUrl(url) {
    try {
        return new URL(url).hostname.replace(/^www\./i, '');
    } catch {
        return url;
    }
}

function readJson(key, fallback = []) {
    try {
        const raw = localStorage.getItem(key);
        if (!raw) return fallback;
        const parsed = JSON.parse(raw);
        return Array.isArray(parsed) ? parsed : fallback;
    } catch {
        return fallback;
    }
}

function writeJson(key, value) {
    localStorage.setItem(key, JSON.stringify(value));
}

function loadSites() {
    return readJson(LS_SITES, []);
}

function saveSites(sites) {
    writeJson(LS_SITES, sites);
}

function loadLeads() {
    return readJson(LS_LEADS, []);
}

function saveLeads(leads) {
    writeJson(LS_LEADS, leads);
}

function updateStats(sites, leads) {
    document.getElementById('statSites').textContent = sites.length;
    document.getElementById('statLeads').textContent = leads.length;
}

function renderSites(sites) {
    sitesList.textContent = sites.length ? sites.join('\n') : 'Список сайтов пуст.';
}

function renderLeads(leads) {
    if (!leads.length) {
        leadsBody.innerHTML = '<tr><td colspan="6">Пока нет данных</td></tr>';
        return;
    }
    leadsBody.innerHTML = '';
    for (const lead of leads) {
        const tr = document.createElement('tr');
        tr.innerHTML = `
            <td>${lead.name || ''}</td>
            <td>${lead.phone || ''}</td>
            <td>${lead.email || ''}</td>
            <td>${lead.company || ''}</td>
            <td>${lead.source_url || ''}</td>
            <td>${new Date(lead.created_at).toLocaleString('ru-RU')}</td>
        `;
        leadsBody.appendChild(tr);
    }
}

function refreshAll() {
    const sites = loadSites();
    const leads = loadLeads();
    updateStats(sites, leads);
    renderSites(sites);
    renderLeads(leads);
}

function parseSitesInput(text) {
    const parts = String(text).split(/[\r\n,;]+/);
    const sites = [];
    for (const item of parts) {
        const normalized = normalizeUrl(item);
        if (normalized) sites.push(normalized);
    }
    return [...new Set(sites)];
}

function makeDemoLead(site) {
    const domain = domainFromUrl(site);
    return {
        name: 'Не указано',
        phone: '',
        email: `info@${domain}`,
        company: domain,
        source_url: site,
        created_at: new Date().toISOString()
    };
}

function leadsToCsv(leads) {
    const rows = [['name', 'phone', 'email', 'company', 'source_url', 'created_at']];
    for (const lead of leads) {
        rows.push([
            lead.name || '',
            lead.phone || '',
            lead.email || '',
            lead.company || '',
            lead.source_url || '',
            lead.created_at || ''
        ]);
    }
    return rows
        .map((row) => row.map((v) => `"${String(v).replace(/"/g, '""')}"`).join(';'))
        .join('\n');
}

document.getElementById('sitesForm').addEventListener('submit', (event) => {
    event.preventDefault();
    const input = document.getElementById('sitesInput');
    const sites = parseSitesInput(input.value);
    if (!sites.length) {
        showStatus('Введите хотя бы один сайт.', 'error');
        return;
    }
    const existing = loadSites();
    const merged = [...new Set([...existing, ...sites])];
    saveSites(merged);
    input.value = '';
    refreshAll();
    showStatus('Сайты сохранены.', 'ok');
});

document.getElementById('collectBtn').addEventListener('click', () => {
    const sites = loadSites();
    if (!sites.length) {
        showStatus('Сначала добавьте сайты.', 'error');
        return;
    }

    const leads = loadLeads();
    const keySet = new Set(leads.map((x) => `${x.email}|${x.phone}|${x.source_url}`.toLowerCase()));
    let added = 0;

    for (const site of sites) {
        const lead = makeDemoLead(site);
        const key = `${lead.email}|${lead.phone}|${lead.source_url}`.toLowerCase();
        if (!keySet.has(key)) {
            leads.push(lead);
            keySet.add(key);
            added++;
        }
    }

    saveLeads(leads);
    refreshAll();
    showStatus(`Демо-сбор завершен. Добавлено лидов: ${added}.`, 'ok');
});

document.getElementById('downloadBtn').addEventListener('click', () => {
    const leads = loadLeads();
    if (!leads.length) {
        showStatus('Нет данных для выгрузки.', 'error');
        return;
    }

    const csv = '\uFEFF' + leadsToCsv(leads);
    const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = 'leads-local-demo.csv';
    a.click();
    URL.revokeObjectURL(url);
    showStatus('CSV скачан.', 'ok');
});

document.getElementById('refreshBtn').addEventListener('click', () => {
    refreshAll();
    showStatus('Данные обновлены.', 'ok');
});

document.getElementById('clearBtn').addEventListener('click', () => {
    localStorage.removeItem(LS_SITES);
    localStorage.removeItem(LS_LEADS);
    refreshAll();
    showStatus('Локальные данные очищены.', 'ok');
});

refreshAll();
