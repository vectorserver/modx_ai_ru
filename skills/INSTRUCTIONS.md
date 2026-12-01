# Инструкция для будущих запросов (MODX 2.8.9-pl)

**Автор:** vectorserver

Этот файл — памятка для следующих задач в этом проекте. Читать вместе с
`modx-2.8.9-admin-prompt.md` в корне проекта.

---

## 1. Порядок работы над любой задачей

1. Прочитать `url.txt` — актуальные `API_URL`, `API_TOKEN` и `API_USER`
   (имя пользователя MODX для заголовка `X-Api-User`).
2. Проверить папку `skills/` — возможно, нужный навык уже есть:

   | Навык | Назначение |
   |---|---|
   | `_boot.php` | канонический набор функций: параметры, `sk_run_processor`, `sk_log_manager`, `sk_element_save` |
   | `site_info.php` | общая разведка: шаблоны, чанки, TV, ресурсы, сниппеты, плагины, настройки |
   | `read_elements.php` | чтение конкретных элементов |
   | `inspect_events.php` | компоненты, `modEvent`, `modPluginEvent`, активные плагины |
   | `read_manager_log.php` | проверка «Журнала системы управления» по API_USER |
   | `create_resource.php` | идемпотентное создание/обновление документов |
   | `create_product.php` | идемпотентное создание/обновление товаров miniShop2 (`msProduct` + `msProductData`) |
   | `create_order.php` | создание/дополнение тестового заказа miniShop2 (позиции, адрес, доставка, оплата, статус) |
   | `create_template.php` | создание/обновление шаблонов |
   | `create_chunk.php` | создание/обновление чанков (в т.ч. пакетом) |
   | `create_snippet.php` | создание/обновление сниппетов |
   | `create_plugin.php` | создание/обновление плагинов и их подписок на события |
   | `create_tv.php` | создание/обновление TV и привязка к шаблонам |
   | `add_provider.php` | идемпотентное добавление/проверка репозитория (провайдера пакетов) |
   | `install_package.php` | скачивание и установка пакета из репозитория по подписи (`signature`) |
   | `scan_local_packages.php` | поиск и установка локальных `*.transport.zip` из `core/packages` |
   | `create_category.php` | идемпотентное создание/обновление категорий miniShop2 (`msCategory`) |
   | `create_static_elements.php` | создание/обновление статических шаблонов/чанков/сниппетов из файлов |
   | `inspect_minishop2.php` | read-only проверка доставок, оплат, производителей, связей, опций, галерей и JS/CSS темы |
   | `set_product_images.php` | идемпотентное обновление `image`/`thumb` товара по загруженной галерее miniShop2 |

3. Для операций с сущностями сторонних компонентов **сначала** выполнить
   `inspect_events.php`, затем действовать по результату.
4. Не создавать временные файлы (`task.php`, `out.txt`, `*.json`, `nul`) в корне
   проекта, кроме перезаписываемого лога ответа `request.json`. Код отправлять
   на сервер через stdin (`code@-`) или из файла навыка (`code@skills/...`).
5. Меняющие скрипты сохранять только как переиспользуемые навыки в `skills/`.

---

## 2. Протокол запросов через `curl.exe`

**Строгое правило для всех агентов: только `curl.exe`.** Любые HTTP-запросы к
сайту и API выполняются исключительно настоящим `curl.exe`. Запрещены
`Invoke-RestMethod`, `Invoke-WebRequest`, алиас `curl` в PowerShell (он вызывает
`Invoke-WebRequest`), `wget`, `python requests`, `node fetch/axios` и другие
HTTP-клиенты. В командах всегда писать именно `curl.exe`.

**Во всех запросах обязательны оба заголовка:** `X-Api-Token` и `X-Api-User`.
Значения брать из `url.txt`. Ответ сохранять в `request.json` (единственный
разрешённый файл-лог в корне проекта).

### Обязательная настройка кодировки (PowerShell 5.1)

**Перед каждым вызовом `curl.exe` первой строкой обязательно выполнить:**

```powershell
$OutputEncoding = [Console]::InputEncoding = [Console]::OutputEncoding = [System.Text.UTF8Encoding]::new()
```

Без этой строки PowerShell 5.1 передаёт stdin/пайп не в UTF-8, и кириллица
на сервере превращается в `????????`. Все файлы в `skills/` хранить строго
в **UTF-8 без BOM**.

```powershell
$OutputEncoding = [Console]::InputEncoding = [Console]::OutputEncoding = [System.Text.UTF8Encoding]::new()
$u = Get-Content url.txt | Out-String
$API_URL   = ([regex]::Match($u,'API_URL=(.+)')).Groups[1].Value.Trim()
$API_TOKEN = ([regex]::Match($u,'API_TOKEN=(.+)')).Groups[1].Value.Trim()
$API_USER  = ([regex]::Match($u,'API_USER=(.+)')).Groups[1].Value.Trim()

$code | curl.exe -s -X POST $API_URL `
  -H "X-Api-Token: $API_TOKEN" `
  -H "X-Api-User: $API_USER" `
  --data-urlencode "code@-" -o request.json
```

Или с навыком из папки `skills/`:

```powershell
curl.exe -s -X POST $API_URL `
  -H "X-Api-Token: $API_TOKEN" `
  -H "X-Api-User: $API_USER" `
  --data-urlencode "code@skills/<навык>.php" `
  -d "параметр=значение" -o request.json
```

> **PowerShell 5.1:** внутренние двойные кавычки в `-d 'p={"a":1}'` съедаются
> оболочкой (`p` приходит как `{a:1}`). JSON-параметр `p` безопасно передавать
> через stdin, а `code` — из файла навыка:
>
> ```powershell
> '{"chunks":[{"name":"tpl.x","content":"..."}]}' | curl.exe -s -X POST $API_URL `
>   -H "X-Api-Token: $API_TOKEN" `
>   -H "X-Api-User: $API_USER" `
>   --data-urlencode "code@skills/create_chunk.php" `
>   --data-urlencode "p@-" -o request.json
> ```
>
> В `cmd.exe` вариант `--data-urlencode 'p={...}'` работает как есть.

Проверка связи и активного пользователя:

```powershell
@'
echo "user=" . ($modx->user ? $modx->user->get("username") : "null")
   . " id=" . ($modx->user ? $modx->user->get("id") : "-") . PHP_EOL;
echo "ctx=" . $modx->context->get("key") . PHP_EOL;
'@ | curl.exe -s -X POST $API_URL `
  -H "X-Api-Token: $API_TOKEN" `
  -H "X-Api-User: $API_USER" `
  --data-urlencode "code@-" -o request.json
Get-Content request.json -Raw
```

---

## 3. Приоритет операций: `runProcessor` → прямой API + события + журнал

Это главное правило проекта. Оно обеспечивает валидацию, работу плагинов и
запись **всех** действий в «Журнал системы управления» от имени `API_USER`
(пользователя из `url.txt`).

### Уровень 1 (основной): штатный процессор

Всегда сначала пытайся выполнить операцию процессором MODX или компонента:

```php
$response = $modx->runProcessor('resource/create', $data);
if (!$response || $response->isError()) {
    throw new Exception(
        $response->getMessage() . ' | ' .
        json_encode($response->getFieldErrors(), JSON_UNESCAPED_UNICODE)
    );
}
$result = $response->getObject();
$id = (is_array($result) && isset($result['id'])) ? (int)$result['id'] : 0;
```

Процессор сам:
- валидирует данные и возвращает ошибки полей (`getFieldErrors()`);
- вызывает нужные системные события (`OnDocFormSave`, `OnTempFormSave` и т.д.);
- пишет действие в «Журнал системы управления» от активного `$modx->user`.
  Шлюз выставляет `$modx->user` из заголовка `X-Api-User`, а `logManagerAction()`
  при `$userId = null` берёт `$this->user->get('id')` — то есть автором записи
  становится `API_USER` из `url.txt`.

**Если процессор вернул ошибку — исправляй данные и повторяй.** Не нужно
молча уходить в прямой API: резервный путь предназначен для случаев, когда
подходящего процессора нет или его нельзя вызвать в текущем контексте.

| Сущность | Процессоры create / update | Событие fallback | `logManagerAction` |
|---|---|---|---|
| Ресурс (`modResource`) | `resource/create`, `resource/update` | `OnDocFormSave` | `resource_create`, `resource_update` |
| Шаблон (`modTemplate`) | `element/template/create`, `element/template/update` | `OnTempFormSave` | `template_create`, `template_update` |
| Чанк (`modChunk`) | `element/chunk/create`, `element/chunk/update` | `OnChunkFormSave` | `chunk_create`, `chunk_update` |
| Сниппет (`modSnippet`) | `element/snippet/create`, `element/snippet/update` | `OnSnipFormSave` | `snippet_create`, `snippet_update` |
| Плагин (`modPlugin`) | `element/plugin/create`, `element/plugin/update` | `OnPluginFormSave` | `plugin_create`, `plugin_update` |
| TV (`modTemplateVar`) | `element/tv/create`, `element/tv/update` | `OnTVFormSave` | `tv_create`, `tv_update` |

Для элементов (шаблон/чанк/сниппет/плагин/TV) в `skills/_boot.php` есть готовый
`sk_element_save($class, $name, $fields, $content, $opts)`: он сам выбирает
процессор, а при его отсутствии делает прямой API + событие + журнал.

### Удаление

Для удаления действует то же правило: сначала штатный процессор
(`element/template/remove`, `element/chunk/remove`, `element/snippet/remove`,
`element/plugin/remove`, `element/tv/remove`, `resource/delete`), затем при
необходимости прямой `->remove()`. Резервный путь обязан вызвать событие и
записать журнал:

| Сущность | Событие fallback | `logManagerAction` |
|---|---|---|
| Ресурс | `OnResourceDelete` (и `OnBeforeDocFormDelete` при жёстком удалении) | `resource_delete` |
| Шаблон | `OnTempFormDelete` | `template_delete` |
| Чанк | `OnChunkFormDelete` | `chunk_delete` |
| Сниппет | `OnSnipFormDelete` | `snippet_delete` |
| Плагин | `OnPluginFormDelete` | `plugin_delete` |
| TV | `OnTVFormDelete` | `tv_delete` |

Перед удалением проверяй связи: шаблон может использоваться ресурсами, TV —
шаблонами, плагин — событиями. Для массового удаления сначала `dry-run` и
подтверждение пользователя.

### Уровень 2 (резервный): прямой xPDO API

Используй `$modx->newObject(...)` / `$modx->getObject(...)` → `->save()` /
`->remove()` **только если** подходящего процессора нет. После каждого
`save()` / `remove()` строго обязательны **оба** шага:

1. **Событие** — чтобы сработали плагины (SEO, транслит, поиск, кэш, версии):

```php
$modx->invokeEvent('OnDocFormSave', array(
    'mode'     => $isNew ? modSystemEvent::MODE_NEW : modSystemEvent::MODE_UPD,
    'id'       => $object->get('id'),
    'resource' => &$object, // для ресурса; для других — template/chunk/snippet/plugin/tv
));
```

2. **Журнал системы управления** — `invokeEvent` сам журнал не пишет:

```php
$userId = ($modx->user && $modx->user->get('id')) ? (int)$modx->user->get('id') : null;
$modx->logManagerAction('resource_update', 'modResource', $object->get('id'), $userId);
```

В навыках для этого есть `sk_log_manager($action, $classKey, $id)`:
он всегда передаёт ID активного `API_USER` явно. В MODX 2.8.9 таблица
`modx_manager_log` содержит только `id, user, occurred, action, classKey, item`
(поля `itemName` нет), а сигнатура метода — 4 аргумента.

### Проверка журнала

После операции убедись, что действие видно в журнале от нужного пользователя:

```powershell
curl.exe -s -X POST $API_URL `
  -H "X-Api-Token: $API_TOKEN" `
  -H "X-Api-User: $API_USER" `
  --data-urlencode "code@skills/read_manager_log.php" `
  -d "limit=20" -d "action=resource_" -o request.json
Get-Content request.json -Raw
```

Параметры: `user` (по умолчанию текущий `API_USER`), `all=1`, `limit`,
`action`, `class_key`, `item`, `q`.

---

## 4. Навыки создания сущностей

Все `create_*.php`:

- сначала проверяют существование объекта и обновляют его, а не создают дубль;
- сначала вызывают штатный процессор;
- при `force_direct=1` или отсутствии процессора идут резервным путём с
  обязательными `invokeEvent` + `logManagerAction`;
- поддерживают `dry_run=1` (показать план без сохранения);
- в ответе возвращают `via: "processor" | "direct"`, `action`, `id`;
- сбрасывают кэш в конце.

Примеры (JSON показан для `cmd.exe`; в PowerShell 5.1 передавай его через
`p@-`, см. §2):

```powershell
# ресурс + TV
--data-urlencode 'p={"pagetitle":"Оставить заявку","template":37,"tvs":{"form_email_to":"info@site.ru"}}'

# чанки пакетом
--data-urlencode 'p={"chunks":[{"name":"tpl.orderForm","content":"..."}]}'

# сниппет
--data-urlencode 'p={"name":"mySnippet","content":"return $modx->getOption(\"site_name\");"}'

# плагин + событие
--data-urlencode 'p={"name":"myPlugin","content":"...","events":["OnDocFormSave"]}'

# TV + привязка ко всем шаблонам
--data-urlencode 'p={"tvs":[{"name":"form_title","caption":"Заголовок","templates":"*"}]}'
```

> `create_plugin.php`: если передать `events`, список подписок синхронизируется
> точно — лишние `modPluginEvent` удаляются, недостающие добавляются.
>
> `create_resource.php`: если хотя бы один TV не привязан к шаблону ресурса,
> навык автоматически уходит на резервный путь (`setTVValue` + `OnDocFormSave`
> + `logManagerAction`), потому что процессор сохраняет только TV, привязанные
> к шаблону. Это поведение видно в поле `via` и в `warnings`.

---

## 4a. miniShop2: товары и заказы (проверено на этом сайте)

Навыки:

- `skills/create_product.php` — товары в категории (`parent`), идемпотентно по
  `alias` + `parent`, поля `price`, `old_price`, `article`, `weight`, `new`,
  `popular`, `favorite`, `source` и обычные поля ресурса.
- `skills/create_order.php` — заказ: `items` (`id`, `count`, опционально `price`,
  `name`, `weight`, `options`), `address`, `delivery`, `payment`, `status`,
  `comment`, `order_id` (дополнить существующий), `dry_run`.

### Важная особенность вызова процессоров miniShop2

`msProduct` при загрузке модели сам делает `require` файлов
`processors/mgr/product/create.class.php` / `update.class.php`. После этого
`$modx->runProcessor('product/create', ...)` получает от `include_once` значение
`1` и ищет несуществующий `modProductCreateProcessor`. То же возможно для других
процессоров компонента.

Поэтому навыки:
1. читают `return '<ClassName>';` из файла процессора;
2. при необходимости подключают файл;
3. вызывают `$className::getInstance($modx, $className, $data)` + `setPath()` +
   `run()`.

Это тот же штатный процессор: проверки, `isError()`/`getFieldErrors()`, события
`msOn*` и запись в журнал сохраняются. Для заказов дополнительно требуется
`require_once MODX_CORE_PATH . 'model/modx/modprocessor.class.php'` (там лежат
`modObjectCreateProcessor` / `modObjectUpdateProcessor`).

Пути процессоров miniShop2: `core/components/minishop2/processors/mgr/`:
`product/create`, `product/update`, `orders/create`, `orders/update`,
`orders/product/create`.

### Схема БД заказов на этом сайте

Таблица `modx_ms2_order_addresses` — **старая**, без `order_id`; связь идёт через
`modx_ms2_orders.address`. Модель miniShop2 при этом новая и ждёт `order_id`,
поэтому `orders/create`/`orders/update` пишут в лог ошибку
`Unknown column 'msOrderAddress.order_id'`, а адрес не сохраняется.

`create_order.php` определяет схему через `SHOW COLUMNS` и для старой схемы пишет
адрес совместимым способом (INSERT/UPDATE по фактическим колонкам + обновление
`modx_ms2_orders.address`), после чего пишет `msorder_update` в журнал.

Проверенный результат: товары `336`, `337` в категории `315`; заказ `1`
(`2611/1`) на 5500 ₽, 2 позиции, статус «Новый», доставка «Самовывоз», оплата
«Оплата наличными».

---

## 4b. Репозитории и установка пакетов (провайдеры MODX)

Провайдер (репозиторий) MODX хранится в `modx_transport_providers`: `name`,
`service_url`, `username`, `api_key`, `active`, `priority`. Провайдер общается с
сервисом по протоколу MODX REST: `GET <service_url><path>` (`package`,
`repository`, `verify` и т.д. возвращают XML).

### `skills/add_provider.php` (идемпотентно)

Проверяет провайдера по `name`; если нет — создаёт штатным процессором
`workspace/providers/create`, если есть и отличается `service_url`/`active` —
обновляет процессором `workspace/providers/update`, затем вызывает `verify()`.
Процессор `create` сам проверяет доступность сервиса.

```powershell
curl.exe -s -X POST $API_URL -H "X-Api-Token: $API_TOKEN" -H "X-Api-User: $API_USER" `
  --data-urlencode "code@skills/add_provider.php" `
  -d "name=modstore.pro" -d "service_url=https://modstore.pro/extras/" -o request.json
```

Ответ: `action` (`created` / `updated` / `exists`), `id`, `active`, `verified`.

### `skills/install_package.php` (идемпотентно)

1. Находит провайдера по имени (`provider`, по умолчанию `modstore.pro`) или id.
2. Если пакет с такой подписью уже установлен — возвращает `already_installed`.
3. Иначе скачивает его через `$provider->transfer($signature)` (то же, что
   процессор `workspace/packages/rest/download`) и ставит штатным процессором
   `workspace/packages/install` (валидация, события `OnPackageInstall`, журнал).
4. Возвращает `action`, `package_name`, `version`, `installed`, `namespace`.

```powershell
# установить pdoTools для MODX 2.8 (подпись задаётся точно!)
curl.exe -s -X POST $API_URL -H "X-Api-Token: $API_TOKEN" -H "X-Api-User: $API_USER" `
  --data-urlencode "code@skills/install_package.php" `
  -d "signature=pdotools-2.14.0-pl" -d "provider=modstore.pro" -o request.json
```

Подпись — это `package_name-версия-release` в нижнем регистре, например
`pdotools-2.14.0-pl`, `minishop2-4.4.2-pl`. Параметр `dry_run=1` показывает план.

### Как подобрать версию под MODX 2.8.9 / PHP 7.4

`$provider->find()` и веб-поиск modstore **не фильтруют по supports** и отдают
последнюю версию, которая может требовать MODX 3 / PHP 8.1 (например,
`pdotools-3.1.0-pl`). Для MODX 2.8.9 берём ветку 2.x. Точные метаданные версии:

```text
GET https://modstore.pro/extras/package?signature=<signature>
```

в ответе `<minimum_supports>`, `<minimum_php>`, `<version_id>`, `<location>`.
Сервис `.../package/versions?package=...` на modstore параметры игнорирует, а
`provider->latest()` с `~2.0` возвращает чужие пакеты — не полагаться на них.

Проверенные версии для MODX 2.8.9-pl / PHP 7.4:

| Пакет | Подпись | minimum_supports | minimum_php |
|---|---|---|---|
| pdoTools | `pdotools-2.14.0-pl` | 2.6 | 7.4 |
| miniShop2 | `minishop2-4.4.2-pl` | 2.3 (supports 2.8) | 7.4 |
| Ace | `ace-1.9.14-pl` | 2.2 | — |
| AjaxForm | `ajaxform-1.2.2-pl` | 2.2 | — |
| Tickets | `tickets-1.14.1-pl` | 2.8 | 7.4 |
| phpThumbOn | `phpthumbon-1.3.5-beta2` | 2.3 | 5.3 |

> **Платные пакеты** (mSearch2/mFilter2, mFilter) через открытый transport-фид
> modstore **не отдаются**: `package?signature=...` возвращает
> `<packages total="0"/>`. Их нельзя скачать `install_package.php` без купленного
> аккаунта. `mFilter` — только MODX 3 + PHP 8.1 + MiniShop3; для MODX 2 фильтр
> `mFilter2` входит в платный `mSearch2`. Не пытаться обходить защиту/лицензию.
>
> Tickets при установке сам подтянул зависимость `Jevix` (через транспортные
> зависимости пакета) — это нормальное поведение, а не ошибка.

Порядок установки: сначала `pdoTools`, затем `miniShop2` (магазин использует
его сниппеты/парсер). После установки проверить: namespace (`pdotools`,
`minishop2`), сниппеты (`pdoResources`, `msProducts`, `msCart`, `msOrder`),
таблицы `modx_ms2_*`, события группы `miniShop2` и активный плагин `miniShop2`.

> `modRestClient` в 2.8.9 помечен deprecated и пишет в лог две строки `ERROR` при
> каждом обращении к провайдеру. Это не ошибка установки — шлюз выводит их в
> `output` перед JSON.

---

## 4c. Локальные пакеты и EncryptedVehicle

### `skills/scan_local_packages.php`

1. Запускает штатный процессор `workspace/packages/scanlocal` — он регистрирует в
   `modTransportPackage` все файлы `core/packages/*.transport.zip`, которых нет в БД.
2. Показывает локальные **неустановленные** пакеты (для них есть zip в
   `core/packages`).
3. С `install=1` ставит их штатным процессором `workspace/packages/install`,
   продолжает работу при ошибке отдельного пакета и возвращает сводку.
   `signatures=a,b` — только указанные; `dry_run=1` — показать план.

```powershell
# только список
curl.exe -s -X POST $API_URL -H "X-Api-Token: $API_TOKEN" -H "X-Api-User: $API_USER" `
  --data-urlencode "code@skills/scan_local_packages.php" -o request.json
# установить все локальные неустановленные
... -d "install=1"
```

### Защищённые пакеты (`encryptedVehicle`)

Часть transport-пакетов modstore шифрует объекты алгоритмом AES-256-CBC
(класс `encryptedVehicle` / `EncryptedVehicle`, константа `version = 2.0.0`).
При установке такой vehicle запрашивает ключ у провайдера:

```text
POST <service_url>package/decode/install
  package=<package_name>&version=<version>&vehicle_version=2.0.0
  &username=<provider.username>&api_key=<provider.api_key>&uuid=...&http_host=...
```

Условия успешной расшифровки (это штатный лицензионный механизм):

1. у записи `modTransportPackage` заполнен `provider` (id провайдера modstore);
2. у провайдера заданы `username`/`api_key` аккаунта modstore, который владеет
   пакетом;
3. версия пакета и `vehicle_version` совпадают.

Если условий нет, установка прерывается:
`Vehicle <guid> ... failed to install and indicated the process should be aborted`,
в логе — `Package can not be decrypted!`, а endpoint отвечает
`<error><message>Could not generate encryption key</message></error>`.

Чтобы повторить установку после получения доступа:

```text
# 1) прописать провайдера в запись пакета
workspace/packages/update  { signature: office-1.9.5-pl, provider: 2 }
# 2) прописать учётку провайдера (add_provider.php username/api_key)
# 3) повторить install
```

**Не пытаться расшифровывать/обходить вручную** — это нарушает лицензию.
После неудачного install могут остаться частичные артефакты (namespace,
system settings, категории); их нужно чистить отдельно и осторожно.

Проверено 2026-12-01: из локальных пакетов установились `msfieldsmanager`,
`mspre`, `msync`; `office` и `yandexmarket2` — зашифрованы и требуют учётку
modstore для получения decode-ключа.

---

## 4d. Fenom-каталог и статические элементы (`core/elements/templates`)

### Обязательные настройки Fenom

- `parser_class = pdoParser`
- `pdotools_fenom_default = 1` — Fenom в сниппетах/pdoTools-чанках;
- `pdotools_fenom_parser = 1` — **обязательно**, иначе шаблоны сайта выводятся
  сырым текстом (`{$_modx->...}` как есть). Пустое значение = выключено.

`system/settings/update` требует поле `namespace` (иначе ошибка
«Пространство имён не указано»): например `pdotools` или `minishop2`.

### Статические элементы

Файлы лежат в `core/elements/templates/...`, элементы создаются навыком
`create_static_elements.php` с `static = 1` и `static_file` = **абсолютный путь**.
Если путь относительный, MODX ищет его от `element_static_path`
(по умолчанию `core/components/`), а не от корня сайта.

```powershell
'{"items":[
  {"type":"chunk","name":"auto.header","file":"C:/.../core/elements/templates/auto/chunks/header.tpl"},
  {"type":"template","name":"auto.catalog","file":"C:/.../core/elements/templates/auto/catalog.tpl"}
]}' | curl.exe -s -X POST $API_URL -H "X-Api-Token: $T" -H "X-Api-User: $U" `
  --data-urlencode "code@skills/create_static_elements.php" --data-urlencode "p@-" -o request.json
```

**CSS внутри Fenom-шаблона** обязательно оборачивать в `{ignore}...{/ignore}`:
иначе `:root{--bg:...}` воспринимается как выражение `{--bg ...}` и страница
падает с `Unexpected token 'bg' in expression`.

### miniShop2: товар на карточке

`msProducts` по умолчанию подставляет `parents = id текущего ресурса`. Поэтому
на странице товара одного `&resources=current` недостаточно — товар не найдётся.
Нужно передавать и родителя:

```fenom
{$_modx->runSnippet('msProducts', [
  'parents' => $_modx->resource.parent,
  'resources' => $_modx->resource.id,
  'limit' => 1,
  'tpl' => 'auto.product.buy'
])}
```

### Структура демо-каталога (создана 2026-12-01)

| Объект | ID |
|---|---|
| Корень «Каталог запчастей» (`msCategory`) | 2 |
| Категории: Двигатель / Подвеска / Тормоза (`msCategory`) | 3 / 4 / 5 |
| Товары miniShop2 (`msProduct`, по 3 в категории) | 6–14 |
| Страница «Корзина» | 15 |
| Страница «Оформление заказа» | 16 |
| Шаблоны `auto.catalog/product/cart/checkout` | 2–5 |
| Чанки `auto.header/footer/category.row/product.row/product.buy` | 52–56 |
| Сниппет `auto.tv` (значение TV) | 31 |
| TV: `vendor`, `sku`, `compatibility`, `material`, `warranty` | 1–5 (шаблон 3) |

Системные настройки: `ms2_template_product_default = 3`,
`ms2_template_category_default = 2`. Корзина/заказ используют штатные
`msCart`/`msOrder` с чанками `tpl.msCart`/`tpl.msOrder` (они уже на Fenom),
своя лёгкая CSS-обёртка в `auto.header`.

Проверка корзины/заказа: товар добавляется POST-запросом к
`/assets/components/minishop2/action.php` (`ms2_action=cart/add`, `id`, `count`,
`options=[]`, `ctx=web`) с сохранением cookie-сессии, затем читаются страницы 15
и 16. Форма заказа выводит `msOrder`, получателя, оплату и доставку.

---

## 4e. Базовые сущности miniShop2, опции и демо-картинки

### Проверка (read-only)

```powershell
curl.exe -s -X POST $API_URL -H "X-Api-Token: $API_TOKEN" -H "X-Api-User: $API_USER" `
  --data-urlencode "code@skills/inspect_minishop2.php" -o request.json
Get-Content request.json -Raw -Encoding UTF8
```

Навык ничего не меняет. Он возвращает доставки, оплаты, производителей, связи,
опции, значения опций, привязку опций к категориям, количество картинок у
каждого товара, наличие `assets/<theme>/css|js` и список `warnings`.

Параметры: `theme=auto` (тема), `products=6,7,8` (только эти товары),
`p={"theme":"auto","products":"6,7"}`.

### Проверенное состояние на 2026-12-01

| Сущность | Таблица | Кол-во / значения |
|---|---|---|
| Варианты доставки | `modx_ms2_deliveries` | 4: Самовывоз (0 ₽), Курьерская доставка (350 ₽), Почта России (450 ₽), Транспортная компания (600 ₽) |
| Способы оплаты | `modx_ms2_payments` | 4: Оплата наличными, Оплата картой онлайн, Банковский перевод, Оплата при получении |
| Доставка ↔ оплата | `modx_ms2_delivery_payments` | 10 связей |
| Производители | `modx_ms2_vendors` | 8: Bosch, NGK, Gates, KYB, Lemförder, TRW, Brembo, ATE |
| Типы связей | `modx_ms2_links` | 2: `one_to_many` «С этим товаром покупают», `many_to_many` «Похожие товары» |
| Связи товаров | `modx_ms2_product_links` | 12 |
| Опции | `modx_ms2_options` | 3: `position`, `volume`, `kit` (тип `combobox`) |
| Значения опций товаров | `modx_ms2_product_options` | 24 |
| Опции категорий | `modx_ms2_category_options` | 7: `position` → категории 4,5; `volume` → 3,5; `kit` → 3,4,5 |
| Галерея | `modx_ms2_product_files` | 108 = 9 товаров × 3 фото × 4 размера |

Товары 6–14 закреплены за категориями через `parent` (`msProduct.parent`).
Таблица `modx_ms2_product_categories` (дополнительные категории) пуста и на этом
сайте не используется. Для «привязки категории» у опций используется
`modx_ms2_category_options`.

### Демо-картинки на товар

В теме `auto` уже лежат по 3 демо-картинки на каждый товар:

```text
assets/auto/img/products/<id>/1.png, 2.png, 3.png
assets/auto/img/products/<id>/small/1.png ...
assets/auto/img/products/<id>/medium/1.png ...
assets/auto/img/products/<id>/large/1.png ...
```

Они зарегистрированы в `modx_ms2_product_files` (по 4 записи на изображение:
оригинал + small/medium/large). `msGallery` выводит все 3 изображения.

Если в `msProductData.image`/`thumb` стоит `NULL`, обновить поля по галерее:

```powershell
# dry-run
curl.exe -s -X POST $API_URL -H "X-Api-Token: $API_TOKEN" -H "X-Api-User: $API_USER" `
  --data-urlencode "code@skills/set_product_images.php" -d "dry_run=1" -o request.json
# применить (ids=6,7 — только выбранные; без ids — все товары)
curl.exe -s -X POST $API_URL -H "X-Api-Token: $API_TOKEN" -H "X-Api-User: $API_USER" `
  --data-urlencode "code@skills/set_product_images.php" -d "ids=6,7" -o request.json
```

Навык вызывает штатный `msProductData::updateProductImage()`: сортирует галерею,
берёт первый активный файл, пишет `image` = URL оригинала и `thumb` = URL
превью, затем пишет `msproduct_update` в журнал и сбрасывает кэш.

### Добавление базовых сущностей

Если сущности отсутствуют, создавать их штатными процессорами miniShop2:

| Сущность | Процессоры |
|---|---|
| Доставка | `settings/delivery/create`, `settings/delivery/update` |
| Оплата | `settings/payment/create`, `settings/payment/update` |
| Связь доставки и оплаты | `settings/delivery/payments/*`, `settings/payment/deliveries/*` |
| Производитель | `settings/vendor/create`, `settings/vendor/update` |
| Тип связи | `settings/link/create`, `settings/link/update` |
| Опция | `settings/option/create`, `settings/option/update`, `settings/option/assign` |
| Опции категории | `category/option/add`, `category/option/update`, `category/option/activate` |
| Галерея | `gallery/upload`, `gallery/update`, `gallery/sort`, `gallery/remove` |

Для опций товара использовать `msProductData::saveOptions()` или
`product/update` с массивом `options`; после изменения проверять
`modx_ms2_product_options`.

### JS/CSS темы

Все стили, скрипты и картинки сайта лежат **только** в `assets/<название_темы>/`.
Текущая тема — `auto`:

| Файл | Размер | Статус |
|---|---:|---|
| `assets/auto/css/style.css` | 4234 | 200 OK |
| `assets/auto/js/jquery.min.js` | 93113 | 200 OK |
| `assets/auto/js/theme.js` | 47 | 200 OK |

Шаблоны и чанки — в `core/elements/templates/auto/`. В `auto.header` подключены
именно `assets/auto/css/style.css`, `assets/auto/js/jquery.min.js` и
`assets/auto/js/theme.js`. miniShop2 сам подключает свои
`assets/components/minishop2/css/web/default.css` и `.../js/web/default.js`
(оба 200 OK). При переносе темы сохранять структуру
`assets/<theme>/{css,js,img}/` и ссылаться на неё через
`{$_modx->config.site_url}assets/<theme>/...`.

### События miniShop2

На 2026-12-01: 50 событий `miniShop2`, активная подписка только у плагина
`miniShop2` на `msOnChangeOrderStatus`. При прямом изменении статуса заказа
вызывать это событие и писать `msorder_update` в журнал.

---

## 5. Навык `skills/inspect_events.php`

Read-only. Ничего не изменяет и не сбрасывает кэш.

### Запуск (PowerShell)

```powershell
curl.exe -s -X POST "<API_URL>" -H "X-Api-Token: <API_TOKEN>" `
  -H "X-Api-User: <API_USER>" `
  --data-urlencode "code@skills/inspect_events.php" `
  -d "active_only=1" -d "limit=500" -o request.json
```

### Параметры

| Параметр | По умолчанию | Описание |
|---|---|---|
| `group` | пусто | фильтр по `modEvent.groupname` (например `miniShop2`) |
| `q` | пусто | подстрока в имени события / плагина / пакета |
| `plugin` | пусто | только события, на которые подписан указанный плагин |
| `active_only` | `1` | `1` — только включённые плагины (`disabled=0`), `0` — все |
| `limit` | `200` | максимум строк в `events` / `third_party` |

Примеры:

```powershell
# все события miniShop2
-d "group=miniShop2"

# где участвует mSearch2
-d "plugin=mSearch2"

# только события Shopkeeper3 с активными плагинами
-d "group=Shopkeeper3" -d "active_only=1"
```

### Структура ответа

- `summary` — всего событий, события сторонних компонентов, активные/отключённые
  подписки, разбивка по группам;
- `components.packages` — установленные транспортные пакеты (могут быть старые
  версии — дедуплицировать по `package`);
- `components.namespaces` — namespace'ы;
- `events` — все события с плагинами (`id`, `name`, `namespace`, `priority`, `disabled`);
- `third_party` — только события сторонних компонентов.

---

## 6. Что учитывать в MODX 2.8.9 (проверено на этом сайте)

- Таблица `modEvent` = `modx_system_eventnames`, **поля `id` нет**, PK — `name`.
- Таблица `modPluginEvent` = `modx_site_plugin_events` (`pluginid`, `event`, `priority`, `propertyset`).
- У `modPlugin` и `modSnippet` **нет поля `namespace`**, а у `modCategory` в этом
  билде 2.8.9 нет ни `namespace`, ни ссылки на него (только `id, parent, category,
  rank`). Поэтому в навыках `namespace` плагина недоступен — ориентироваться на
  имя плагина и таблицу `modx_namespaces`.
- Класс `modTransportPackage` без отдельного сервиса не грузится — читать
  таблицу `modx_transport_packages` напрямую.
- `release` — зарезервированное слово MySQL 8, в SQL брать в backticks.
- `$modx->getTableName()` уже возвращает имя в backticks — повторно не оборачивать.
- `$modx->query($sql)` в этом билде принимает **один** аргумент и НЕ связывает
  `?`-параметры: значения подставлять через `$modx->quote()` (готовые помощники —
  `sk_rows()`, `ie_rows()`, `si_rows()`, `ml_quote()`).
- Для ресурсов TV передаются процессору как `tv{id}`; после процессора полезно
  проверить `getTVValue()` и при расхождении сообщить, что TV не привязан к шаблону.
- `modManagerLog` = `modx_manager_log`: поля `id, user, occurred, action, classKey, item`;
  поля `itemName` нет, а `logManagerAction($action, $classKey, $objectId, $userId = null)`
  принимает 4 аргумента.
- В процессорах элементов свойства передаются как `propdata`, а у TV input/output
  свойства — через `inopt_*` / `prop_*` (не через `properties`).
- Не использовать имя переменной `$user` в коде навыков: шлюз хранит в ней объект
  `modUser` и после `eval()` обращается к `$user->get('username')`.

---

## 7. События при изменениях

Если процессор использован — события уже вызваны. Если сработал резервный путь,
вызывать вручную:

- ресурсы — `OnDocFormSave` (создание/обновление), `OnResourceDelete` / `OnResourceUndelete`;
- шаблоны — `OnTempFormSave`; чанки — `OnChunkFormSave`;
- сниппеты — `OnSnipFormSave`; TV — `OnTVFormSave`; плагины — `OnPluginFormSave`;
- пользователи — `OnUserSave`;
- сброс кэша — `OnSiteRefresh` (или `$modx->cacheManager->refresh()`).

Для сущностей сторонних компонентов (товары/заказы miniShop2, тикеты Tickets,
заказы Shopkeeper3, настройки ClientConfig, таблицы MIGXdb) **предпочтительно**
использовать родные процессоры `$modx->runProcessor(...)`, а не прямую запись в БД.

Перед изменением сущности компонента:

1. `inspect_events.php` с `group=<компонент>` — посмотреть его события и плагины;
2. проверить, есть ли активные подписки (`active_only=1`);
3. вызвать процессор компонента; если его нет — прямой API + `invokeEvent` +
   `logManagerAction`.

---

## 8. Снимок событий сторонних компонентов (на 2026-12-01)

| Группа | Событий | Активных подписок | Кто подписан |
|---|---:|---:|---|
| miniShop2 | 50 | 1 | собственный плагин `miniShop2` — `msOnChangeOrderStatus` |
| Tickets | 34 | 3 | `mSearch2`: OnCommentDelete/Remove/Save |
| Shopkeeper3 | 17 | 4 | `giftCards`, `shk_send_order_iiko` |
| mspricelist | 8 | 0 | — |
| Fred | 7 | 3 | `FredCropper`, `FredFAEditor`, `FredRTETinyMCE`, `FredAceIntegration` |
| msPromoCode2 | 6 | 0 | — |
| Babel | 3 | 0 | — |
| pdoTools | 1 | 1 | `modUtilities`: pdoToolsOnFenomInit |

Сторонние плагины также висят на ядерных событиях, которые нужно вызывать:

- `OnDocFormSave` — Babel, Fred, modDevTools, mSearch2, SEO Suite, Tickets, VersionX;
- `OnResourceDelete` / `OnResourceUndelete` — mSearch2;
- `OnUserSave` — officeAuth, Tickets;
- `OnSiteRefresh` — pdoTools, Tickets;
- `OnWebPagePrerender` — AdminPanel, Fred, frontViewData, pdoTools, Tickets;
- `OnHandleRequest` — Comparison, frontViewData, HybridAuth, logRotation,
  modUtilities, Office, officeAuth, shk_contextSwitch.

> Снимок устаревает после установки/обновления компонентов. Перед ответственной
> задачей перезапускать `inspect_events.php`, а не доверять таблице вслепую.

---

## 9. Чек-лист перед изменением

- [ ] Прочитан `url.txt`.
- [ ] Все HTTP-запросы выполнены только через `curl.exe` (без `Invoke-WebRequest`/`Invoke-RestMethod`/алиаса `curl`).
- [ ] Для miniShop2 проверены доставки, оплаты, производители, связи, опции и по 3 демо-картинки на товар (`inspect_minishop2.php`).
- [ ] Проверены JS/CSS темы в `assets/<theme>/` и ссылки в `auto.header`.
- [ ] Проверены `skills/`, выбран подходящий навык.
- [ ] Для сторонних компонентов выполнен `inspect_events.php`.
- [ ] Сначала используется `runProcessor`, проверяются `isError()` / `getFieldErrors()`.
- [ ] Если процессора нет — прямой API + `invokeEvent` + `logManagerAction` с ID `API_USER`.
- [ ] Проверена идемпотентность (`getObject` перед созданием).
- [ ] Для массовых изменений сначала `dry_run=1` и подтверждение пользователя.
- [ ] После операции `read_manager_log.php` подтверждает запись от `API_USER`.
- [ ] В конце — сброс кэша (`$modx->cacheManager->refresh()`).
