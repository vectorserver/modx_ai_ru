# Реестр проверенных навыков (`skills/`)
> ⚠️ **ПЕРЕД написанием кода в `tmp/run_task.php` обязательно сверься с этим списком.** Не пиши заново то, что уже есть. Копируй рабочие шаблоны вызовов из навыков.

Перед написанием кода в `tmp/run_task.php` сверься со списком — не пиши заново то, что уже есть:

- **Ядро и диагностика:** `_boot.php` (помощники `sk_run_processor`, `sk_log_manager`, `sk_element_save`), `siteInfo.php`, `readElements.php`, `inspectEvents.php`, `readManagerLog.php`, `enableFriendlyUrls.php`, `systemSettings.php`, `cacheClear.php`, `context.php`, `mediaSource.php`, `browser.php`, `search.php`, `errorLog.php`, `readErrorLog.php`.
- **Сущности и права:** `modResource.php` (при отсутствии привязки TV уходит в `direct` + `setTVValue`), `modTemplate.php`, `modChunk.php` (пакетом `chunks`), `modSnippet.php`, `modPlugin.php` (точная синхронизация `events`), `modTemplateVar.php` (`templates:"*"`), `modUser.php`, `role.php`, `resourceGroup.php`.
- **Пакеты и провайдеры:** `modTransportProvider.php`, `modTransportPackage.php`, `modTransportPackageLocal.php`, `inspect_encrypted_package.php`, `test_package_decode.php`, `install_encrypted_package.php`, `cleanup_package_attempt.php`.
- **miniShop2:** `inspectMinishop2.php`, `msCategory.php`, `msProduct.php`, `msOrder.php`, `msProductImages.php`, `msProductPrice.php` (передает полный набор полей, чтобы не сбросить чекбоксы), `msOption.php`, `msProductLink.php`, `msDelivery.php`, `msPayment.php`, `msVendor.php`, `msField.php`, `msPre.php`, `msync.php`.
- **Компоненты (данные):** `formitForm.php` (`decrypt=1`), `migxConfig.php`, `ticket.php`, `phpthumbon.php`, `versionX.php`, `yandexMarketFeed.php`, `modalConsole.php`, `officeAuth.php`, `ajaxForm.php`, `jevix.php`.
- **Справочники:** `fenomSyntax.php`, `fenom_modx.php`.

## Сниппеты pdoTools (обязательно использовать!)

**Правило:** В шаблонах и чанках использовать ТОЛЬКО сниппеты pdoTools для вывода списков. Не использовать прямые SQL-запросы, `getCollection()`, `query()`.

| Задача | Сниппет | Пример параметров |
|--------|---------|-------------------|
| **Категории (только категории, не товары!)** | `pdoResources` | `parents=22, depth=1, class=msCategory, where='{"class_key":"msCategory"}', sortby=menuindex, sortdir=ASC, showHidden=1, limit=100, tpl=tpl.category.row` |
| **Товары категории / каталог** | `msProducts` | `parents=22, limit=12, sort=id, sortdir=ASC, tpl=tpl.product.row` |
| **Меню** | `pdoMenu` | `parents=0, level=1, outerTpl=tpl.menu.outer, rowTpl=tpl.menu.row, activeRowTpl=tpl.menu.row.active` |
| **Хлебные крошки** | `pdoCrumbs` | `showHome=1, tpl=@INLINE <a href="{$link}">{$menutitle}</a>, tplCurrent=@INLINE <span>{$menutitle}</span>, separator= / ` |
| **Пагинация** | `pdoPage` | `parents=22, limit=20, pageVarKey=page, nestedResources=1` |

**КРИТИЧНО про ссылки и списки:**
- `{$link}` заполняется только при `useWeblinkUrl=1`. **Надёжно — всегда `{$id | url}`** (кроме `pdoMenu`, где `{$link}` есть).
- `pdoMenu` rowTpl получает `{$link}` и `{$menutitle}` — **НЕ `{$wrap}`**.
- `pdoResources` с `class=msCategory` **без `where class_key`** вернёт и товары-дети. Всегда добавляй `depth=1` + `where`.
- `msProducts` **не поддерживает `exclude`** — исключай через `'resources' => '-' ~ $_modx->resource.id`.
- Список оборачивай в `<div class="md-grid">...</div>` — контейнер сам не создаётся.

## Fenom Syntax (ОБЯЗАТЕЛЬНО!)

**ИСТОЧНИК:** https://github.com/fenom-template/fenom/blob/master/docs/ru/readme.md

### Базовый синтаксис
```
Переменные:        {$var}, {$user->name}, {$user['name']}
Системные MODX:    {$_modx->resource.pagetitle}, {$_modx->config.site_name}
Строки:            {'text'}, {"text {$var} text"}
Числа:             {123}, {1.5}
Массивы:           ['key' => 'val', 'key2' => 'val2']
```
> ⚠️ `{$.php...}` в этом проекте **НЕ РАБОТАЕТ** (`pdotools_fenom_php` выключен). Не используй php-акцессор.

### Подключение чанков
```
{'chunk_name' | chunk}              — подключить чанк (ОСНОВНОЙ способ)
{'chunk_name' | chunk : ['a' => 1]} — чанк с параметрами
{include 'chunk_name'}              — тоже допустимо
```

### Модификаторы
```
{$var|upper}            — верхний регистр
{$var|lower}            — нижний регистр
{$var|truncate:80:'...'} — обрезка
{$var|escape}           — экранирование
{$var|replace:'a':'b'}  — замена
{$var|length}           — длина
{$var|number:0}         — округление до целого (НЕ {round($var)}!)
{$var|number:0:''(' ')}  — число с разделителем тысяч
```

### Условия и циклы
```
{if $cond}...{elseif $cond2}...{else}...{/if}
{foreach $items as $key => $val}...{/foreach}
```

### Операторы
```
Сравнение:   ==, !=, <, >, <=, >=, ===, !==
Логика:      &&, ||, !, and, or, xor
Тернарный:   $a ? $b : $c, $a ?: $c
Проверка:    $var?, $var!
Содержание:  $val in $array
```

### Fenom + MODX
```
$_modx->resource.pagetitle    — поля ресурса (и поля miniShop2: price, article, old_price)
$_modx->config.site_name      — системные настройки
{$_modx->resource.id | url}   — ссылка на ресурс (НАДЁЖНО, в отличие от {$link})
{'chunk' | chunk}             — результат чанка
```

### Fenom + pdoTools
```
{'pdoMenu' | snippet : ['parents' => 0, 'level' => 1]}
{'pdoCrumbs' | snippet : ['showHome' => 1]}
{'msProducts' | snippet : ['parents' => 22, 'limit' => 12]}
{'pdoResources' | snippet : ['parents' => 22, 'depth' => 1, 'class' => 'msCategory', 'where' => '{"class_key":"msCategory"}']}
```

### КРИТИЧНЫЕ ПРАВИЛА
1. `<style>` и `<script>` ОБЯЗАТЕЛЬНО в `{ignore}...{/ignore}`.
2. CSS/JS в атрибутах: `{$var}` оборачивать в {}: `style="color: {$color}"`.
3. Не использовать `{php}` и прямые SQL-запросы.
4. Для некэшируемых сниппетов: `{'!msProducts' | snippet}`.
5. Неизвестная функция (напр. `{round(...)}`) → pdoTools ищет сниппет с таким именем и падает в лог. Используй модификаторы.
6. Арифметика по ценам miniShop2: сначала убери пробел — `($old_price|replace:" ":"")`.

### Миграция с [[...]]
```
[[*pagetitle]]        -> {$_modx->resource.pagetitle}
[[++site_name]]       -> {$_modx->config.site_name}
[[+placeholder]]      -> {$placeholder}
[[~15]]               -> {15 | url}
[[\$chunk]]           -> {include 'chunk'}
[[!Snippet]]          -> {'!Snippet' | snippet}
```

### Примеры шаблонов

**Базовый шаблон:**
```
{include 'auto.head'}
{include 'auto.header'}

{$content}

{include 'auto.footer'}
```

**Шаблон с условиями:**
```
{if $_modx->resource.id == 1}
    <section class="hero">Главная страница</section>
{elseif $_modx->resource.parent == 5}
    <section class="category">Категория</section>
{else}
    <section class="page">{$_modx->resource.pagetitle}</section>
{/if}
```

**Цикл с foreach (MIGX/JSON):**
```
{set $items = $_modx->resource.my_migx | fromJSON}
{foreach $items as $item}
    <div class="item">
        <h3>{$item.title}</h3>
        <p>{$item.description}</p>
    </div>
{/foreach}
```
