# Процессоры MODX, события и Fenom

> ⚠️ **ЭТОТ ФАЙЛ — ЗАКОН. Нарушение любого пункта = баг.** Если правило непонятно — остановись и спроси, не импровизируй.

## 0. ЖЁСТКИЕ ПРАВИЛА ДЛЯ АГЕНТА (проверяй КАЖДЫЙ раз)

1. **Работать ТОЛЬКО через `send_server.bat`** (`modx-prompt.md`, п.1). Никаких `curl.exe`, `.ps1`, `;`, `|` в PowerShell-однострочниках.
2. **Перед задачей прочитай:** `modx-prompt.md` → `docs/skills-registry.md` → `docs/modx-core.md` → `docs/site-context.md`. Только потом пиши код.
3. **Разовый код — только в `tmp/run_task.php`.** После выполнения **ОБЯЗАТЕЛЬНО удалить** файл (`Remove-Item tmp/run_task.php`). `tmp/` в конце задачи должен быть **пустым**.
4. **В `skills/` переносить только после** `"success": true` и явного разрешения пользователя. Запрещены префиксы `get_`, `quick_`, `test_`, `fix_`, `temp_`, `check_`.
5. **Мутации — только штатными процессорами** (`runProcessor`). Прямой `save()` — резерв, и тогда ОБЯЗАТЕЛЬНО `invokeEvent()` + `logManagerAction($action,$classKey,$id,$userId)`.
6. **Запрещено** писать в БД напрямую, писать `{php}` в шаблоны, сохранять элементы без событий/журнала.
7. **После ЛЮБОЙ правки** элементов/шаблонов/настроек: `$modx->cacheManager->refresh()` и прочитать `skills/readErrorLog.php`.
8. **Проверяй результат по HTTP** (`webfetch`), а не только по БД. Страница должна реально отдавать правильный HTML.
9. **Не доверяй памяти о структуре** — она в `docs/site-context.md`, но перед правкой сверяйся с реальным `siteInfo.php` (ID могли измениться).
10. **Ключи/URL только из `url.txt`** — см. `modx-prompt.md`, п.0.
11. **Папки `memory/` НЕТ.** Не создавай её и не пиши туда. Все знания — **только** в `docs/` (`site-context.md`, `modx-core.md`, `skills-registry.md`).

## Таблица процессоров и fallback-событий

| Сущность | Процессоры (`create/update/remove`) | События fallback (`save / delete`) | `logManagerAction` |
| :--- | :--- | :--- | :--- |
| `modResource` | `resource/{create,update,delete}` | `OnDocFormSave` / `OnResourceDelete` | `resource_{create,update,delete}` |
| `modTemplate` | `element/template/{create,update,remove}` | `OnTempFormSave` / `OnTempFormDelete` | `template_{create,update,delete}` |
| `modChunk` | `element/chunk/{create,update,remove}` | `OnChunkFormSave` / `OnChunkFormDelete` | `chunk_{create,update,delete}` |
| `modSnippet` | `element/snippet/{create,update,remove}` | `OnSnipFormSave` / `OnSnipFormDelete` | `snippet_{create,update,delete}` |
| `modPlugin` | `element/plugin/{create,update,remove}` | `OnPluginFormSave` / `OnPluginFormDelete` | `plugin_{create,update,delete}` |
| `modTemplateVar` | `element/tv/{create,update,remove}` | `OnTVFormSave` / `OnTVFormDelete` | `tv_{create,update,delete}` |

- **TV:** создание через `element/tv/create`, привязка к шаблонам через `element/tv/update` (`templates` = массив ID), значения через `resource/update` (`tv{id}`).
- **Свойства:** в процессорах элементов — `propdata`, у TV — `inopt_*` / `prop_*`.
- **Ресурсы:** заполнять `pagetitle`, `longtitle`, `description`, `alias` (транслит, нижний регистр), `published => 1`, `parent`, чистый HTML в `content` (без `<html>`, `<head>`, `<body>`).

## ⚠️ Fenom: `{ignore}` НЕ РАБОТАЕТ (проверено на этом сервере)

- **`{ignore}...{/ignore}` в чанках/шаблонах этого сайта НЕ защищает JS/CSS.** Fenom всё равно парсит содержимое, и минифицированный JS с `{(` или `{m[` падает с `Unexpected token 'm' ... near '{(m'`.
- **Правило:** в инлайн `<script>`/`<style>` ставить **пробел после `{` и перед `}`**:
  `function () { var q = ...; }` — а не `function(){var q=...;}`.
- Проблемные конструкции: `{(`, `{m[`, `{var`, `{{`. Безопасно: `{ ` (пробел), ` }` (пробел).
- Если JS минифицирован и содержит `{(` — **переформатировать** вручную (метрика, аналитика и т.п.).

## ⚠️ Порядок парсинга Fenom в шаблоне vs контенте (частая ловушка)

- `modResource::process()` вызывает `modTemplate::process()`, а тот — `processElementTags(..., processUncacheable=false)`. **Fenom НЕ применяется к содержимому шаблона на этом этапе.**
- Fenom применяется позже, в `modResource::parseContent()` (с `processUncacheable=true`) — уже к собранному `_output`.
- Поэтому `{'chunk' | chunk}` **в шаблоне не раскрывается**, а **в контенте ресурса — раскрывается**.
- **Практика:** оболочку (`head`/`header`/`footer`/модалки) подключать из **контента ресурса**, а не из шаблона; либо проверять результат по HTTP.

## Правила Fenom (`pdoTools`) — ЗАПОМНИ, ЭТО ЧАСТЫЕ БАГИ

- Вёрстку делать на Fenom (`{$_modx->resource.pagetitle}`, `{$_modx->config.site_name}`, `{15 | url}`, `{'Chunk' | chunk}`, `{'!pdoPage' | snippet}`).
- **Чанки подключай через фильтр:** `{'auto.head' | chunk}` — **НЕЛЬЗЯ** `{include "chunk:auto.head"}` (ломает pdoTools парсер с ошибкой `Provider for 'chunk' not found`).
- **`{$link}` заполняется только при `useWeblinkUrl=1`.** В `pdoResources`/`msProducts` по умолчанию `link` пустой. **Безопасный способ ссылки на ресурс — всегда `{$id | url}`** (модификатор `url`). В `pdoMenu` `{$link}` есть всегда.
- **`pdoMenu` rowTpl получает `{$link}` и `{$menutitle}`, НЕ `{$wrap}`.** `{$wrap}` — это только `tplInner`/`outerTpl` (Wayfinder-наследие). Неправильно: `<li>{$wrap}</li>`. Правильно: `<li><a href="{$link}">{$menutitle}</a></li>`.
- **Неизвестная функция в Fenom → pdoTools пытается вызвать сниппет с этим именем.** Пример бага: `{round(...)}` → `Could not load snippet "round"`. Для округления используй модификатор `| number:0` (или `| round`). `{$.php.round()}` запрещён (php-акцессор выключен).
- **Цены miniShop2 приходят форматированными (с пробелом тысяч): `"4 100"`.** Арифметика по ним даёт `Division by zero` / мусор. Перед вычислениями убирай пробел: `($old_price|replace:" ":"")`.
- **`msProducts` НЕ поддерживает `exclude`.** Исключать товар — через `'resources' => '-' ~ $_modx->resource.id` (строка с минусом) или `'resources' => -1` для исключения текущего.
- **`pdoResources` с `class=msCategory` НЕ фильтрует `class_key` автоматически** — в результат попадут и товары-дети. Для списка категорий ВСЕГДА добавляй `'depth' => 1` и `'where' => '{"class_key":"msCategory"}'`.
- **Списки оборачивай в контейнер сетки** `<div class="md-grid">...</div>` — сам сниппет контейнер не создаёт.
- Не использовать `{php}` и опасные методы `$_modx`.
- При изменении статических файлов на диске очищать `core/cache/default/pdotools/`.

## Ассеты сайта (частая причина «стилей нет», 404 и MIME `text/html`)

- **Файлы обязаны лежать НА СЕРВЕРЕ в `assets/auto/{css,js,img}/`**, а не только в репозитории. Репозиторий — источник, но браузер читает серверный `MODX_BASE_PATH . 'assets/auto/...'`.
- Если в консоли `Refused to apply style ... MIME type ('text/html')` или `404` — значит файла на сервере **нет** (сервер отдаёт страницу 404 с `text/html`). Проверь `is_file(MODX_BASE_PATH . 'assets/auto/css/style.css')` и при отсутствии скопируй из репозитория.
- Ссылки на ассеты — от корня: `{$_modx->config.site_url}assets/auto/...`.
- **jQuery обязателен для miniShop2.** Если в консоли `jQuery is not defined` / `miniShop2 is not defined` — в `<head>` (чанк `auto.head`) не подключён jQuery. Подключай `{$_modx->config.site_url}assets/auto/js/jquery.min.js` **до** скриптов miniShop2.

## Ловушки ядра MODX 2.8.9

- `friendly_alias_translit = russian` требует `core/components/translit/modtransliterate.class.php` (+ копия в `model/translit/`).
- После `use_alias_path=1` в `auto.header` добавлен `<base href="{$_modx->config.site_url}">`; при смене настроек URI вызывать `system/refreshuris`.
- `modEvent` не имеет `id` (PK = `name`). У `modPlugin`, `modSnippet`, `modCategory` нет поля `namespace`.
- `accessAction` не существует — читать через `modAction` + `modx_access_action`.
- `$modx->query($sql)` не биндит `?` — экранировать через `$modx->quote()`.
- `modRestResponse` не имеет `toArray()` — использовать `toXml()` и поле `response`.

## Чек-лист завершения задачи (выполнять ВСЕГДА)

- [ ] Задача выполнена штатными процессорами (+ события/журнал для резервного пути).
- [ ] `$modx->cacheManager->refresh()` вызван.
- [ ] `skills/readErrorLog.php` прочитан — новых ошибок нет.
- [ ] Страницы проверены по HTTP (`webfetch`) — HTML корректный.
- [ ] `tmp/run_task.php` и любые временные файлы **удалены**; `tmp/` пуст.
- [ ] Папка `memory/` **не создавалась** (её не существует — знания только в `docs/`).
- [ ] Изменения внесены в репозиторий (при необходимости) и в `docs/` при появлении новых фактов.
