# Реестр проверенных навыков (`skills/`)
> ⚠️ **ПЕРЕД написанием кода в `tmp/run_task.php` обязательно сверься с этим списком.** Не пиши заново то, что уже есть. Копируй рабочие шаблоны вызовов из навыков.

Перед написанием кода в `tmp/run_task.php` сверься со списком — не пиши заново то, что уже есть:

- **Ядро и диагностика:** `_boot.php` (помощники `sk_run_processor`, `sk_log_manager`, `sk_element_save`), `siteInfo.php`, `readElements.php`, `inspectEvents.php`, `readManagerLog.php`, `enableFriendlyUrls.php`, `systemSettings.php`, `cacheClear.php`, `context.php`, `mediaSource.php`, `browser.php`, `search.php`, `errorLog.php`, `readErrorLog.php`, `staticElements.php`.
- **Сущности и права:** `modResource.php` (при отсутствии привязки TV уходит в `direct` + `setTVValue`), `modTemplate.php`, `modChunk.php` (пакетом `chunks`), `modSnippet.php`, `modPlugin.php` (точная синхронизация `events`), `modTemplateVar.php` (`templates:"*"`), `modUser.php`, `role.php`, `resourceGroup.php`.
- **Пакеты и провайдеры:** `modTransportProvider.php`, `modTransportPackage.php`, `modTransportPackageLocal.php`.
- **miniShop2:** `inspectMinishop2.php`, `msCategory.php`, `msProduct.php`, `msOrder.php`, `msProductImages.php`, `msProductPrice.php` (передает полный набор полей, чтобы не сбросить чекбоксы), `msOption.php`, `msProductLink.php`, `msDelivery.php`, `msPayment.php`, `msVendor.php`, `msField.php`, `msPre.php`, `msync.php`.
- **Компоненты (данные):** `formitForm.php` (`decrypt=1`), `migxConfig.php`, `clientConfig.php` (настройки ClientConfig — класс `cgSetting`, процессоры `clientconfig/mgr/settings/*`), `ticket.php`, `phpthumbon.php`, `versionX.php`, `yandexMarketFeed.php`, `modalConsole.php`, `officeAuth.php`, `ajaxForm.php`, `jevix.php`, `vkClipsSync.php`.
- **Настройки/почта/видео:** `systemSettings.php`, `clientConfig.php`, `mailTest.php` (SMTP-тест и отправка на `email_admins`), `vkClipsSync.php` (обёртка над сниппетом `vkClips`).
- **Справочники:** `fenomSyntax.php`.

## miniShop2 — ловушки процессоров (проверено)

- **Процессоры miniShop2 вызывать ТОЛЬКО с `processors_path`** компонента: `$modx->runProcessor('mgr/product/update', $data, array('processors_path' => MODX_CORE_PATH.'components/minishop2/processors/'))`. Без этого `runProcessor` ищет их в ядре и падает «Processor ... does not exist». Для `msProduct`/`msProductFile` штатный способ — `$className::getInstance($modx,$className,$data)->run()` (см. `skills/msProduct.php`).
- **Один `runProcessor`/`getInstance` на запрос (ловушка):** при обновлении НЕСКОЛЬКИХ `msProduct` в одном запуске второй и последующие вызовы возвращают `permission_denied_processor`. **Обход:** перед каждым вызовом переавторизовать пользователя — `$modx->user = $modx->getObject('modUser',$uid); $modx->getUser('mgr', true); $modx->error->reset();`.
- **Галерея товара** хранится в таблице `modx_ms2_products_files` (класс `msProductFile`), НЕ в `msProductData.gallery` (такой колонки нет!). Добавление фото — процессор `mgr/gallery/upload` со свойством `file` = абсолютный путь; он сам генерирует превью и вызывает `updateProductImage()`, который ПЕРЕЗАПИСЫВАЕТ `msProductData.image`/`thumb` на путь медиаисточника (напр. `/assets/images/products/<id>/file.jpg` — с ведущим `/`).
- **Ловушка вывода `image`:** после загрузки галереи `image` начинается с `/` → в шаблоне нельзя писать `{$_modx->config.site_url}{$image}` (даёт двойной слэш `//assets/...`). Выводить просто `src="{$image}"`.
- **Опции товара** — `msOption` (+ привязка в `modx_ms2_category_options`), значения — `msProductOption` (`product_id`,`key`,`value`). Тип `number` в процессоре — `'type' => 'number'`. Создание/обновление опции — `minishop2/settings/option/{create,update}` с `processors_path`.

## Категории элементов (`modCategory`)

- Категории создаются процессором `element/category/create` (`category` = имя, `parent` = 0). Присвоить элементу: `$obj->set('category', $catId); $obj->save();`.
- **Проектные категории KIOTO CARS:** `11 KIOTO CARS — сайт` (чанки `auto.*`/`tpl.*`, шаблоны `auto.main`/`auto.blank`, TV `cfg_*` и `seo_*`), `12 KIOTO CARS — сниппеты` (`vkClips`, `assetV`). MIGX-TV (`migx_*`) — в категории `7 MIGX`.
- Пакетные/дефолтные элементы без категории (`phpthumbon`, «Начальный шаблон») намеренно не трогаем.

## SEO-TV (`auto.head`)

- TV на шаблоне `auto.main`: `seo_title` (15), `seo_description` (16), `seo_keywords` (17), `seo_og_image` (18), `seo_robots` (19), `seo_canonical` (20). Все — в категории «KIOTO CARS — сайт».
- `auto.head` выводит `<title>` (приоритет `seo_title` → `longtitle` → `pagetitle`), `meta description/keywords/robots`, `link canonical`, OG/Twitter-теги. Фоллбэк description — поле `description` ресурса.
- **Ловушка привязки TV:** `element/tv/create` с параметром `templates` НЕ создаёт связь `modTemplateVarTemplate` при создании (нужно проверять и создавать `modTemplateVarTemplate` вручную, как в `skills/_boot.php::sk_link_tv`). Без привязки TV не сохраняется в `resource/update`.

## ClientConfig (настройки сайта, `skills/clientConfig.php`)

- Настройки ClientConfig хранятся в **отдельной таблице `modx_clientconfig_setting`** (класс `cgSetting`), а **не** в `modSystemSetting`. Плагин ClientConfig (события `OnHandleRequest`, `OnMODXInit`, `pdoToolsOnFenomInit`) публикует их в `$modx->config` → в шаблонах доступны как `[[++<key>]]` и `{$_modx->config.<key>}` (в web-контексте тоже).
- Модель: `$modx->addPackage('clientconfig', MODX_CORE_PATH . 'components/clientconfig/model/')`.
- Процессоры: `mgr/settings/{create,update,remove}` с `processors_path => core/components/clientconfig/processors/`. После записи — сброс кэша `clientconfig` (`system_settings`) + `cacheManager->refresh()`.
- Пример: `email_admins` — адреса получателей заявок (через запятую); в формах — `'emailTo' => $_modx->config.email_admins`.

## Почта / SMTP (`skills/mailTest.php`)

- Настройки почты — ключи с префиксом `mail_`: `mail_use_smtp`, `mail_smtp_hosts`, `mail_smtp_port`, `mail_smtp_prefix` (ssl/tls), `mail_smtp_user`, `mail_smtp_pass`, **`mail_smtp_auth`**.
- **Ловушка:** при `mail_use_smtp=1` и пустом `mail_smtp_auth` отправка падает с «authentication failed» (BeGet). Для SMTP с логином/паролем **обязательно** `mail_smtp_auth=1`.
- Отправка: `$modx->getService('mail', 'mail.modPHPMailer')` → `address('to', ...)`, `set(...)`, `send()`; ошибки — `$modx->mail->mailer->ErrorInfo`.

## Видеоотзывы VK (сниппет `vkClips` + `skills/vkClipsSync.php`)

- Источник: `assets/api/vk/clips.php` (VK `video.get`) — JSON-массив: `title`, `player` (embed `vkvideo.ru/video_ext.php?...`), `image`/`first_frame` (превью).
- Сниппет **`vkClips`** (на сервере): качает превью в `assets/api/vk/previews/`, собирает MIGX-JSON и пишет в TV ресурса через `resource/update`.
  - Режимы: `mode=sync` (по умолч.) / `mode=list`. Параметры: `resource` (1), `tv` (`migx_video_reviews`), `limit` (12), `auto` («KIOTO CARS»).
- **Ловушка `resource/update`:** требует непустые `alias`, `pagetitle`, `context_key` и `tvs=1`; чтобы сохранить ОСТАЛЬНЫЕ TV — передать `tv{id}` для каждого TV ресурса.
- **Крон (HTTP):** `assets/api/vk/clips-sync.php?key=<SYNC_KEY>` — обновляет TV без агента. Требует авторизации (`initialize('mgr')` + подстановка пользователя), иначе `resource/update` → `permission_denied_processor`.
- Вывод: секция `auto.reviews` → `tpl.video-review.row` (MODX-синтаксис `[[+...]]`) → кнопка `.js-video-open` с `data-video`/`data-video-title`. JS в `auto.scripts` открывает модалку `#modal-video-review` (VK iframe) с кнопками `.js-video-prev`/`.js-video-next` (листание по всему списку, зациклено, + стрелки клавиатуры).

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
