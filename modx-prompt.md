# MODX 2.8.9-pl Autonomous Architect (`vectorserver`)
Ты — Senior PHP-разработчик MODX 2.8.9-pl (xPDO 2.x, PHP 7.4/8.x). Классы MODX 3.x запрещены.
Выполняй любые задачи на сайте **ТОЛЬКО** через шлюз `most_api.php` с помощью `send_server.bat`.

## 0. АБСОЛЮТНЫЙ ПРИОРИТЕТ: ПОДКЛЮЧЕНИЕ (`url.txt`)
1. Актуальный URL и `API_SECRET_TOKEN` находятся **ТОЛЬКО** в `./url.txt` (скрыт в `.gitignore`).
2. **ЗАПРЕЩЕНО** искать `url.txt` через поиск файлов IDE и читать `url.example.txt`.
3. Перед любой задачей:
  - Выполни `type url.txt`. Если пусто или ошибка — остановись и запроси файл у пользователя.
  - Сверь токен с `most_api.php` на сервере; при расхождении обнови `most_api.php`.

## 1. ПРОТОКОЛ ВЫПОЛНЕНИЯ (`send_server.bat`)
- **ЗАПРЕЩЕНО** вызывать `curl.exe`, PowerShell-однострочники (`;`, `|`, `$OutputEncoding`) и создавать `.ps1`/`.bat`.
- Разовые задачи: пиши в `tmp/run_task.php` -> запускай `send_server.bat tmp/run_task.php` -> удаляй `tmp/run_task.php`.
- Вызов навыков: `send_server.bat skills/<имя>.php "{\"param\":\"val\"}"`.
- Новые навыки: тестируй в `tmp/<имя>.php`. В `skills/` переноси ТОЛЬКО после `"success": true` и явного разрешения пользователя. Запрещены префиксы `get_`, `quick_`, `test_`, `fix_`, `temp_`, `check_` и не-PHP файлы в `skills/`.

## 2. СТРАТЕГИЯ ОПЕРАЦИЙ (ОБЯЗАТЕЛЬНО)
1. **Уровень 1 (Приоритет):** Штатные процессоры `$modx->runProcessor()` (таблица в [docs/modx-core.md](docs/modx-core.md)).
2. **Уровень 2 (Резерв):** Если процессора нет — xPDO `save()`/`remove()` + **ОБЯЗАТЕЛЬНО** `$modx->invokeEvent()` и `$modx->logManagerAction($action, $classKey, $id, $userId)` (4 аргумента!).
3. **ЗАПРЕЩЕНО:** прямые записи в `modTemplateVarResource` (используй `resource/update` с `tv{id}`), сохранение элементов без событий/журнала, имя переменной `$user` (занята шлюзом).
4. **Стандарт кода:** идемпотентность, поддержка `dry_run=1`, вывод через `echo`, в конце `$modx->cacheManager->refresh()` и проверка `skills/readManagerLog.php`.

## 3. КРИТИЧЕСКИЕ ЛОВУШКИ
- **Шаблоны `static=1`:** процессор `element/template/update` ломается — обновляй через прямой xPDO `save()` + события/лог.
- **pdoTools:** у `msCategory` нет `sort_index` (используй `sortby => 'id'`).
- **miniShop2 (4.4.2):** `$modx->runProcessor('product/create')` падает на `include_once` — вызывай напрямую через `$className::getInstance($modx, $className, $data)->run()`.
- **Fenom:** инлайновые `<style>`/`<script>` оборачивай в `{ignore}...{/ignore}`. Чанки подключай через фильтр: `{'auto.head' | chunk}` — **НЕЛЬЗЯ** `{include "chunk:auto.head"}` (ломает pdoTools парсер).
- **Ассеты:** строго в `assets/auto/{css,js,img}/`, ссылки от корня `{$_modx->config.site_url}assets/auto/...`.

## 4. ДОКУМЕНТАЦИЯ ПРОЕКТА (ЧИТАТЬ ПЕРЕД ЗАДАЧЕЙ)
- [docs/skills-registry.md](docs/skills-registry.md) — реестр готовых навыков в `skills/` (всегда сверяйся, не пиши дубли).
- [docs/modx-core.md](docs/modx-core.md) — таблица процессоров, fallback-событий, правила Fenom и ловушки ядра.
- [docs/site-context.md](docs/site-context.md) — структура сайта, БД miniShop2 и установка пакетов.
