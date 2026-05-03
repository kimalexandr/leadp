<!doctype html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Lead DMP Platform</title>
    <link rel="stylesheet" href="public/styles.css">
</head>
<body>
<main class="container">
    <h1>Lead DMP Platform</h1>
    <p class="lead">
        Добавьте сайты конкурентов вручную или по ключевому запросу, соберите контакты людей (имя, телефон, email) и скачайте в Excel.
    </p>

    <div class="stats" id="stats">
        <div class="stat-box"><span>Сайтов</span><strong id="statSites">0</strong></div>
        <div class="stat-box"><span>Лидов</span><strong id="statLeads">0</strong></div>
        <div class="stat-box"><span>Новых (последний запуск)</span><strong id="statLastAdded">0</strong></div>
    </div>

    <section class="card">
        <h2>1) Добавить сайты вручную</h2>
        <form id="sitesForm">
            <textarea id="sitesInput" rows="4" placeholder="Пример: hangar-example.ru, https://angar-montazh.ru"></textarea>
            <button type="submit">Сохранить сайты</button>
        </form>
    </section>

    <section class="card">
        <h2>2) Запуск по основным запросам</h2>
        <form id="batchSearchForm">
            <textarea id="batchQueriesInput" rows="4">монтаж ангаров
ангары под ключ
изготовление ангаров
строительство ангаров
быстровозводимые ангары
строительство складских ангаров
проектирование ангаров
возведение ангаров
производство ангаров
заказать ангар
металлоконструкции ангары
утепленные ангары
промышленные ангары
строительство быстровозводимых зданий
монтаж металлоконструкций ангар
ангар цена
строительство ангара цена
ангар для производства под ключ</textarea>
            <button type="submit">Найти сайты и сразу собрать лиды</button>
        </form>
        <p class="hint">Один запуск: поиск сайтов по запросам, сбор контактов с найденных площадок и поиск горячих заявок (спрос) по тем же ключевым фразам.</p>
    </section>

    <section class="card">
        <h2>3) Поиск горячих заявок (спрос)</h2>
        <form id="demandSearchForm">
            <textarea id="demandQueriesInput" rows="4">монтаж ангара
строительство ангара
ангар под ключ
быстровозводимый ангар
изготовление ангара</textarea>
            <button type="submit">Найти заявки с телефонами</button>
        </form>
        <p class="hint">Ищет страницы, где есть явный спрос (ищу, нужен, требуется, заказ) и контакты.</p>
    </section>

    <section class="card">
        <h2>4) Список сайтов и сбор</h2>
        <div class="row">
            <button id="collectBtn" type="button">Загрузить лиды со всех сайтов</button>
            <button id="refreshBtn" type="button" class="secondary">Обновить</button>
        </div>
        <div id="runLog" class="run-log">Лог запуска: ожидание действий...</div>
        <p id="lastRunInfo" class="hint"></p>
        <div id="sitesList" class="sites-list"></div>
    </section>

    <section class="card">
        <h2>5) Экспорт</h2>
        <div class="row">
            <a class="button-link" href="api/export-csv.php">Скачать CSV</a>
        </div>
        <p class="hint">CSV открывается в Excel. Колонки: name, phone, email, company, source_url.</p>
    </section>

    <p id="status" class="status"></p>

    <section class="card task-control">
        <div class="row">
            <strong>Текущая операция:</strong>
            <span id="currentTaskText" class="task-text">Нет активных операций</span>
            <button id="stopBtn" type="button" class="danger" disabled>Остановить</button>
        </div>
        <p class="hint">Если операция зависла, нажмите «Остановить», затем «Обновить».</p>
    </section>

    <section class="card auto-control">
        <h2>Автономный режим</h2>
        <div class="row">
            <label for="autoIntervalInput">Интервал (мин):</label>
            <input id="autoIntervalInput" type="number" min="5" max="180" value="20">
            <label class="checkbox-row" for="autoIncludeDemand">
                <input id="autoIncludeDemand" type="checkbox" checked>
                Добавлять поиск спроса в цикл
            </label>
            <button id="autoStartBtn" type="button">Включить автосбор</button>
            <button id="autoStopBtn" type="button" class="secondary" disabled>Выключить автосбор</button>
        </div>
        <p id="autoModeInfo" class="hint">Автосбор выключен.</p>
        <p class="hint">Для полностью автономной работы без открытой страницы вызовите `api/auto-tick.php` по расписанию (раз в 1 минуту через cron/планировщик задач).</p>
    </section>

    <section class="card">
        <h2>Телефоны по сайтам конкурентов</h2>
        <p class="hint">После сбора здесь видно, с каких сайтов конкурентов найдены номера.</p>
        <div id="phonesSummary" class="phones-summary">Пока нет данных</div>
    </section>

    <section class="card">
        <h2>Горячие заявки</h2>
        <div class="table-wrap">
            <table>
                <thead>
                <tr>
                    <th>Запрос</th>
                    <th>Телефон</th>
                    <th>Email</th>
                    <th>Источник</th>
                    <th>Интент</th>
                    <th>Дата</th>
                </tr>
                </thead>
                <tbody id="demandLeadsBody">
                <tr><td colspan="6">Пока нет данных</td></tr>
                </tbody>
            </table>
        </div>
    </section>

    <section class="card">
        <h2>Лиды</h2>
        <p id="leadsHint" class="hint" aria-live="polite"></p>
        <div class="table-wrap">
            <table>
                <thead>
                <tr>
                    <th>Имя</th>
                    <th>Телефон</th>
                    <th>Email</th>
                    <th>Компания</th>
                    <th>Источник</th>
                    <th>Дата</th>
                </tr>
                </thead>
                <tbody id="leadsBody">
                <tr><td colspan="6">Пока нет данных</td></tr>
                </tbody>
            </table>
        </div>
    </section>
</main>
<script src="public/app.js"></script>
</body>
</html>
