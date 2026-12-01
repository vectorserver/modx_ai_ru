# Памятка для задач и навыков (`skills/` — MODX 2.8.9-pl)
**Автор:** vectorserver | Читать вместе с системной инструкцией в корне проекта.

---

## 0. Протокол запросов и консоли (строго)
- **Только `curl.exe` напрямую в PowerShell.** Категорически запрещены `bash`, `sh`, `wsl`, `git-bash`, локальный `python`/`php`/`node`, `Invoke-RestMethod`, `Invoke-WebRequest`, алиас `curl`, `wget`, Postman.
- **Кодировка и вывод:** все файлы в `skills/` — в **UTF-8 без BOM**. В корне запрещены временные файлы/логи (`task.php`, `out.txt`, `nul`, лишние `*.json`), кроме перезаписываемого `request.json`.
- **Обязательный шаблон команды (PowerShell 5.1):**
  ```powershell
  $OutputEncoding = [Console]::InputEncoding = [Console]::OutputEncoding = [System.Text.UTF8Encoding]::new()
  $u = Get-Content url.txt | Out-String
  $API_URL   = ([regex]::Match($u,'API_URL=(.+)')).Groups[1].Value.Trim()
  $API_TOKEN = ([regex]::Match($u,'API_TOKEN=(.+)')).Groups[1].Value.Trim()
  $API_USER  = ([regex]::Match($u,'API_USER=(.+)')).Groups[1].Value.Trim()

  # Вариант А: код из stdin (code@-) или из файла (code@skills/<навык>.php)
  @'
  echo "user=" . ($modx->user ? $modx->user->get("username") : "null") . PHP_EOL;
  '@ | curl.exe -s -X POST $API_URL -H "X-Api-Token: $API_TOKEN" -H "X-Api-User: $API_USER" --data-urlencode "code@-" -o request.json

  # Читабельный вывод JSON в консоль (без одной строки и \uXXXX):
  Get-Content -Raw -Encoding UTF8 request.json | ConvertFrom-Json | ConvertTo-Json -Depth 10
  ```
  *(В PowerShell 5.1 двойные кавычки в `-d 'p={"a":1}'` съедаются — передавай JSON через `p@-`: `'{"chunks":[...]}' | curl.exe ... --data-urlencode "code@skills/create_chunk.php" --data-urlencode "p@-" -o request.json`. Если сервер вернул не JSON, а HTML/текст ошибки — выводи через `Get-Content -Raw -Encoding UTF8 request.json`.)*

---

## 1. Реестр навыков (`skills/`)
Перед задачей проверь `skills/`. Меняющие скрипты сохраняй только как переиспользуемые навыки. Все `create_*.php` идемпотентны, идут по схеме `runProcessor` -> прямой API (`invokeEvent` + `logManagerAction`), поддерживают `dry_run=1`, возвращают `via`, `action`, `id` и сбрасывают кэш.

- **Ядро и диагностика:** `_boot.php` (помощники `sk_run_processor`, `sk_log_manager`, `sk_element_save`), `site_info.php` (общая разведка), `read_elements.php`, `inspect_events.php` (события/плагины компонентов), `read_manager_log.php` (параметры: `user`, `all=1`, `limit`, `action`, `class_key`, `item`, `q`), `enable_friendly_urls.php` (`friendly_urls=1`, `friendly_urls_strict`, `friendly_alias_realtime`, `friendly_alias_translit`, `friendly_alias_translit_class`, `use_alias_path`, `use_frozen_parent_uris`, `refresh_uris=1`, `htaccess=1`, `dry_run=1` — настройки через `system/settings/update`, пересчёт URI через `system/refreshuris`, `rename(ht.access, .htaccess)`).
- **Сущности MODX:** `create_resource.php` (если TV не привязан к шаблону — уходит в `direct` + `setTVValue`), `create_template.php`, `create_chunk.php` (пакетом `chunks`), `create_snippet.php`, `create_plugin.php` (`events` синхронизируются точно), `create_tv.php` (`templates:"*"` для всех), `create_static_elements.php` (`static=1`, `static_file` = **абсолютный путь**).
- **Пакеты и провайдеры:** `add_provider.php` (`name`, `service_url`), `install_package.php` (`signature`, `provider`, `dry_run=1`), `scan_local_packages.php` (`install=1`, `signatures=a,b`, `dry_run=1`).
- **miniShop2:** `create_category.php`, `create_product.php`, `create_order.php` (`items`, `address`, `delivery`, `payment`, `status`, `comment`, `order_id`), `inspect_minishop2.php` (read-only: `theme=auto`, `products=6,7`), `set_product_images.php` (`ids=6,7`, `dry_run=1` — вызывает `msProductData::updateProductImage()`), `set_product_price.php` (`article` или `id`, `price`, `old_price`, `dry_run=1` — `product/update` с полным набором текущих полей, т.к. процессор обнуляет не переданные чекбоксы; резерв — `msProductData->save()` + `OnDocFormSave` + `product_update`).

---

## 2. Приоритет операций: `runProcessor` -> Прямой API
1. **Уровень 1 (Основной):** `\(modx->runProcessor(...)`. Проверяй `\)response->isError()`; при ошибке исправляй данные и повторяй.
2. **Уровень 2 (Резерв):** прямой xPDO (`newObject`/`getObject` -> `save()`/`remove()`), только если процессора нет. После **обязательны** оба вызова:
  - `\(modx->invokeEvent(...)` с `'mode' => \)isNew ? modSystemEvent::MODE_NEW : modSystemEvent::MODE_UPD` и ссылкой на объект;
  - `modx->logManagerAction(action, classKey, id, \(userId)` (4 аргумента, `itemName` в таблице нет).  \vert{} Сущность \vert{} Процессоры create / update / remove \vert{} События fallback (save / delete) \vert{} `logManagerAction` \vert{} \vert{}---\vert{}---\vert{}---\vert{}---\vert{} \vert{} `modResource` \vert{} `resource/{create,update,delete}` \vert{} `OnDocFormSave` / `OnResourceDelete` \vert{} `resource_{create,update,delete}` \vert{} \vert{} `modTemplate` \vert{} `element/template/{create,update,remove}` \vert{} `OnTempFormSave` / `OnTempFormDelete` \vert{} `template_{create,update,delete}` \vert{} \vert{} `modChunk` \vert{} `element/chunk/{create,update,remove}` \vert{} `OnChunkFormSave` / `OnChunkFormDelete` \vert{} `chunk_{create,update,delete}` \vert{} \vert{} `modSnippet` \vert{} `element/snippet/{create,update,remove}` \vert{} `OnSnipFormSave` / `OnSnipFormDelete` \vert{} `snippet_{create,update,delete}` \vert{} \vert{} `modPlugin` \vert{} `element/plugin/{create,update,remove}` \vert{} `OnPluginFormSave` / `OnPluginFormDelete` \vert{} `plugin_{create,update,delete}` \vert{} \vert{} `modTemplateVar` \vert{} `element/tv/{create,update,remove}` \vert{} `OnTVFormSave` / `OnTVFormDelete` \vert{} `tv_{create,update,delete}` \vert{}  ---  ## 3. Специфика miniShop2 и сайта (на 2026-12-01) - **Вызов процессоров MS2:** при загрузке `msProduct` подключается файл процессора, из-за чего `\)modx->runProcessor('product/create')` ломается на `include_once` (`1`). Вызывать напрямую через класс: прочитать `return '<ClassName>';` из `core/components/minishop2/processors/mgr/...`, подключить `modprocessor.class.php` (для заказов) и вызвать `className::getInstance(modx, className, data)->run()`.
- **БД заказов:** `modx_ms2_order_addresses` старой схемы (без `order_id`, связь через `modx_ms2_orders.address`). `create_order.php` учитывает это через `SHOW COLUMNS`. Проверено: товары `336`, `337` в категории `315`; заказ `1` (`2611/1`) на 5500 ₽.
- **Справочники и БД MS2:**
  - `modx_ms2_deliveries` (4): Самовывоз (0 ₽), Курьер (350 ₽), Почта (450 ₽), ТК (600 ₽); `modx_ms2_payments` (4); `modx_ms2_delivery_payments` (10).
  - `modx_ms2_vendors` (8): Bosch, NGK, Gates, KYB, Lemförder, TRW, Brembo, ATE.
  - `modx_ms2_links` (2: `one_to_many`, `many_to_many`), `modx_ms2_product_links` (12).
  - `modx_ms2_options` (3: `position`, `volume`, `kit`), `modx_ms2_product_options` (24), `modx_ms2_category_options` (7).
  - `modx_ms2_product_files` (108 = 9 товаров × 3 фото × 4 размера в `assets/auto/img/products/<id>/{small,medium,large}/`).
  - Товары привязаны к категориям только через `msProduct.parent` (`modx_ms2_product_categories` пуста).
  - Процессоры справочников: `settings/{delivery,payment,vendor,link,option}/*`, `settings/delivery/payments/*`, `settings/payment/deliveries/*`, `category/option/{add,update,activate}`, `gallery/{upload,update,sort,remove}`.
- **Fenom и тема `auto`:**
  - Обязательны настройки: `parser_class = pdoParser`, `pdotools_fenom_default = 1`, `pdotools_fenom_parser = 1` (при изменении передавать `namespace`).
  - CSS в Fenom-шаблонах оборачивать в `{ignore}...{/ignore}`. В `msProducts` на странице товара передавать `'parents' => \(_modx->resource.parent` и `'resources' => \)_modx->resource.id`.
  - **Структура каталога:** корень «Каталог запчастей» (`id=2`), категории Двигатель/Подвеска/Тормоза (`3/4/5`), товары (`6–14`), Корзина (`15`), Заказ (`16`), шаблоны `auto.*` (`2–5`, по умолчанию: категория `2`, товар `3`), чанки `auto.*` (`52–56`), сниппет `auto.tv` (`31`), TV `vendor, sku, compatibility, material, warranty` (`1–5`). Ассеты строго в `assets/auto/{css,js,img}/`, шаблоны в `core/elements/templates/auto/`.
  - Проверка корзины: POST на `/assets/components/minishop2/action.php` (`ms2_action=cart/add`, `id`, `count`, `options=[]`, `ctx=web`) с cookie-сессией.


---

## 4. Пакеты (MODX 2.8.9 / PHP 7.4) и EncryptedVehicle
- **Проверка совместимости:** `GET https://modstore.pro<sig>` (`<minimum_supports>`, `<minimum_php>`). Проверенные версии: `pdotools-2.14.0-pl`, `minishop2-4.4.2-pl`, `ace-1.9.14-pl`, `ajaxform-1.2.2-pl`, `tickets-1.14.1-pl` (тянет `Jevix`), `phpthumbon-1.3.5-beta2`. Порядок: сначала `pdoTools`, затем `miniShop2`.
- **Ограничения:** платные пакеты (`mSearch2/mFilter2`) без купленной учётки не отдаются; `mFilter` — только MODX 3. `modRestClient` в 2.8.9 пишет 2 строки `ERROR` (deprecated) при обращении к провайдеру — это не ошибка.
- **Локальные / EncryptedVehicle:** из `core/packages` установлены `msfieldsmanager`, `mspre`, `msync`. Пакеты `office` и `yandexmarket2` зашифрованы (`encryptedVehicle` AES-256-CBC) — для установки нужны `provider` в `modTransportPackage` и `username`/`api_key` владельца в провайдере. Не обходить защиту вручную.

---

## 5. Ловушки MODX 2.8.9 и снимок событий (на 2026-12-01)
- **Ловушки ядра:**
  - `friendly_alias_translit = russian` требует сервис `translit.modTransliterate` (`friendly_alias_translit_class_path` = `core/components/`). Пакета `translit` в сборке не было — добавлен свой класс `core/components/translit/modtransliterate.class.php` (+ копия в `model/translit/`), класс `modTransliterate::translate($str, 'russian')`. Без него при `friendly_alias_realtime=1` в лог пишутся `ERROR Could not load class: modTransliterate` и alias не транслитерируется.
  - После `use_alias_path=1` ссылки `{$id | url}` / `{$_modx->makeUrl(id)}` относительные — на вложенных страницах они ломаются. В `auto.header` добавлен `<base href="{$_modx->config.site_url}">`.
  - Смена `use_alias_path`/`friendly_urls_strict` требует пересчёта URI: `system/refreshuris` (он рекурсивно обновляет детей), иначе в `modx_site_content.uri` останутся «плоские» адреса.
  - `modEvent` (`modx_system_eventnames`) не имеет `id` (PK = `name`). У `modPlugin`, `modSnippet`, `modCategory` нет поля `namespace`.
  - `modTransportPackage` читать напрямую из таблицы `modx_transport_packages`; `release` в SQL брать в backticks; `\$modx->getTableName()` уже возвращает имя в backticks.
  - `modx->query(sql)` не биндит `?`-плейсхолдеры — экранировать через `\(modx->quote()` (или `sk_rows()`). - В процессорах элементов свойства передаются как `propdata`, у TV — как `inopt_*` / `prop_*`. - **Не использовать имя переменной `\)user`** в коде навыков — шлюз хранит в ней объект `modUser` и читает `\(user->get('username')` после `eval()`. - **Снимок активных подписок (`inspect_events.php` перезапускать перед задачей):** - `miniShop2` (50 событий): только `miniShop2` -> `msOnChangeOrderStatus`. - `Tickets` (34): `mSearch2` -> `OnCommentDelete/Remove/Save`. - `Shopkeeper3` (17): `giftCards`, `shk_send_order_iiko`. - `Fred` (7): `FredCropper`, `FredFAEditor`, `FredRTETinyMCE`, `FredAceIntegration`. - `pdoTools` (1): `modUtilities` -> `pdoToolsOnFenomInit`. - Ядерные события с плагинами: `OnDocFormSave` (Babel, Fred, modDevTools, mSearch2, SEO Suite, Tickets, VersionX), `OnResourceDelete/Undelete` (mSearch2), `OnUserSave` (officeAuth, Tickets), `OnSiteRefresh` (pdoTools, Tickets), `OnWebPagePrerender` (AdminPanel, Fred, frontViewData, pdoTools, Tickets), `OnHandleRequest` (Comparison, frontViewData, HybridAuth, logRotation, modUtilities, Office, officeAuth, shk_contextSwitch).  ---  ## 6. Чек-лист 1. Прочитать `url.txt`; работать строго через `curl.exe` + UTF-8 + `request.json` с читабельным выводом. 2. Проверить `skills/` и при необходимости выполнить `inspect_events.php` / `inspect_minishop2.php`. 3. Выполнить задачу (`runProcessor` -> `direct` + `invokeEvent` + `logManagerAction`), для массовых правок сначала `dry_run=1`. 4. Проверить запись в журнале через `read_manager_log.php` и сбросить кэш (`\)modx->cacheManager->refresh()`).
