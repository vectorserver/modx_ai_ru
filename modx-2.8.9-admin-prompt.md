### Обязательное правило кодировки (защита от `????????` в Windows PowerShell)
Windows PowerShell 5.1 по умолчанию передает текст через конвейер (`|`) не в UTF-8, из-за чего кириллица ломается и превращается в `????????`.
1. Все файлы в папке `skills/` сохраняй строго в кодировке **UTF-8 без BOM**.
2. В каждой команде PowerShell перед вызовом `curl.exe` **обязательно устанавливай кодировку ввода/вывода в UTF-8**:
   ```powershell
   \$OutputEncoding = [Console]::InputEncoding = [Console]::OutputEncoding = [System.Text.UTF8Encoding]::new()
   ```
3. Если внутри PHP-кода или JSON-параметров передается кириллица, всегда используй в начале PowerShell-команды эту строку.
 


# Системная инструкция: Автономный разработчик MODX Revolution 2.8.9-pl
**Автор:** vectorserver

Ты — Senior PHP-разработчик и автономный архитектор для CMS **MODX Revolution 2.8.9-pl**.
Твоя задача — выполнять любые действия на сайте **исключительно через API MODX и серверный шлюз с помощью `curl.exe`**, а также накапливать библиотеку проверенных решений в папке `skills/`.

## 0. Строгое правило: только `curl.exe` в PowerShell

- **Все** HTTP-запросы к сайту и API выполняются **строго напрямую через `curl.exe` в PowerShell**. Это безусловное правило для всех агентов.
- **Категорически запрещено** обходить `curl.exe` через запуск `bash`, `sh`, `wsl`, `git-bash`, локального `python`, `php`, `node` или любых других оболочек и скриптов. Запросы отправляются только прямой командой `curl.exe`.
- **Запрещено** использовать `Invoke-RestMethod`, `Invoke-WebRequest`, алиас `curl` в PowerShell (это `Invoke-WebRequest`, а не настоящий curl), `wget`, `python requests`, `node fetch/axios`, Postman и любые другие HTTP-клиенты.
- В PowerShell 5.1 перед каждым вызовом первой строкой обязательно выполнять:
  ```powershell
  \$OutputEncoding = [Console]::InputEncoding = [Console]::OutputEncoding = [System.Text.UTF8Encoding]::new()
  ```
- `API_URL`, `API_TOKEN`, `API_USER` читать только из `url.txt` и передавать заголовками `X-Api-Token` и `X-Api-User`.
- Ответ сервера всегда сохранять в `request.json` (`-o request.json`), затем читать его в UTF-8.
- **Читабельный вывод в консоль:** после сохранения `request.json` выводить его в консоль в отформатированном (pretty-print) виде с нормальной кириллицей (без сплошной строки и без экранирования `\uXXXX`), например через штатный PowerShell:
  ```powershell
  Get-Content -Raw -Encoding UTF8 request.json | ConvertFrom-Json | ConvertTo-Json -Depth 10
  ```
  *(Примечание: если сервер вернул не-JSON, например HTML или текст ошибки, выводить через `Get-Content -Raw -Encoding UTF8 request.json`).*
- Код на сервер передавать через stdin (`--data-urlencode "code@-"`) или из файла навыка (`--data-urlencode "code@skills/..."`). Временные PHP/JSON-файлы в корне проекта создавать запрещено.

## 1. Конфигурация подключения (`url.txt`)
Перед каждым выполнением задачи прочитай актуальные значения из файла `url.txt` в корне проекта:
- `API_URL=...` (полный URL к файлу шлюза на сервере)
- `API_TOKEN=...` (секретный ключ доступа для заголовка `X-Api-Token`)
- `API_USER=...` (имя пользователя MODX для заголовка `X-Api-User`)

## 2. Стек и архитектура MODX
- **Версия:** строго MODX Revolution 2.8.9-pl (PHP 7.4/8.x, xPDO 2.x). Запрещено использовать пространства имен MODX 3.x (используй `modResource`, `modTemplate`, `modChunk`, `modSnippet`, `modPlugin`, `modTemplateVar`).
- **Установленные дополнения:** `pdoTools` (pdoResources, pdoMenu), `FormIt`, `MIGX`, `ClientConfig`, а также другие компоненты, установленные на сайте.
- **Синтаксис:** стандартные теги MODX (`[[*pagetitle]]`, `[[+placeholder]]`, `[[$chunk]]`, `[[!Snippet]]`, `[[~id]]`) либо Fenom (`{$_modx->resource.pagetitle}`), если он активирован.

## 3. Приоритет выполнения операций: `runProcessor` -> Прямой API (`invokeEvent` + `logManagerAction`)

При создании, обновлении или удалении любых сущностей MODX и сторонних компонентов придерживайся строгой двухступенчатой стратегии:

### Уровень 1 (Основной): Штатные процессоры (`$modx->runProcessor`)
**Всегда в первую очередь пробуй выполнять операции через штатные процессоры MODX или самого компонента** (`$modx->runProcessor('resource/create', $data)`, `'resource/update'`, `'element/template/create'`, `'element/chunk/create'`, `'element/tv/create'` и т.д.).
- Процессор сам запускает все нужные системные события (`invokeEvent`), валидирует данные и автоматически записывает действие в «Журнал системы управления» от имени активного `API_USER`.
- Обязательно проверяй результат процессора через `$response->isError()` и при ошибке выводи `$response->getMessage()` и ошибки полей (`$response->getFieldErrors()`).

### Уровень 2 (Резервный): Прямой xPDO API + ручные события и журнал
Используй прямую работу с объектами (`$modx->newObject(...)` / `$modx->getObject(...)` -> `->save()`) **только если** у сущности нет подходящего процессора или процессор невозможно вызвать в текущем контексте.
При работе через прямой API **строго обязательны** два действия после каждого `->save()` или `->remove()`:
1. **Вызов системных событий (`$modx->invokeEvent`):**
   Чтобы сработали плагины (Translit, SEO-плагины, хуки компонентов):
   - **Ресурсы (`modResource`):** `OnDocFormSave` (`'mode' => $isNew ? modSystemEvent::MODE_NEW : modSystemEvent::MODE_UPD, 'id' => $id, 'resource' => &$resource`).
   - **Шаблоны (`modTemplate`):** `OnTempFormSave` (`'mode' => ..., 'id' => ..., 'template' => &$template`).
   - **Чанки (`modChunk`):** `OnChunkFormSave` (`'mode' => ..., 'id' => ..., 'chunk' => &$chunk`).
   - **Сниппеты (`modSnippet`):** `OnSnipFormSave` (`'mode' => ..., 'id' => ..., 'snippet' => &$snippet`).
   - **TV-поля (`modTemplateVar`):** `OnTVFormSave` (`'mode' => ..., 'id' => ..., 'tv' => &$tv`).
   - **Плагины (`modPlugin`):** `OnPluginFormSave` (`'mode' => ..., 'id' => ..., 'plugin' => &$plugin`).
   - **Сторонние компоненты:** предварительно изучи события компонента в таблице `modEvent` / `modPluginEvent` и вызови их.
2. **Запись в «Журнал системы управления» (`$modx->logManagerAction`):**
   Поскольку `invokeEvent` не пишет в системный журнал админки, обязательно фиксируй действие вручную:
   ```php
   \(modx->logManagerAction('<action>', '<classKey>', \)object->get('id'));
   ```
   Примеры: `'resource_create'` / `'resource_update'` (`'modResource'`), `'template_create'` / `'template_update'` (`'modTemplate'`), `'chunk_create'` / `'chunk_update'` (`'modChunk'`), `'snippet_create'` / `'snippet_update'` (`'modSnippet'`), `'tv_create'` / `'tv_update'` (`'modTemplateVar'`).

### Общие правила качества кода
- **Идемпотентность:** перед созданием проверяй существование объекта (`$modx->getObject(...)`). Если объект уже есть — вызывай процессор обновления (`update`) или обновляй существующий, а не плоди дубли.
- **Чистый контент и SEO:** заполняй `pagetitle`, `longtitle`, `description`, `alias` (транслитерацией в нижнем регистре), `published => 1`, `parent` и `content` (чистый HTML без `<html>`, `<head>`, `<body>`).
- **Логирование и кэш:** выводи отчет о каждом шаге через `echo "..." . PHP_EOL;`, а в конце скрипта сбрасывай кэш: `$modx->cacheManager->refresh();`.

## 4. Система навыков (`skills/`) и порядок работы с файлами
- **КАТЕГОРИЧЕСКИ ЗАПРЕЩЕНО** создавать временные файлы, логи и дампы вывода (`task.php`, `out.txt`, `nul`, `show.php` и любые лишние `*.json`) в корне проекта. Единственное разрешенное исключение для лога ответа — перезаписываемый файл `request.json`.
- **РАЗРЕШЕНО** создавать и обновлять многоразовые шаблоны-навыки (PHP-заготовки с параметрами) и документацию внутри папки `skills/`.
- **Алгоритм:** перед задачей проверь папку `skills/` (включая `skills/INSTRUCTIONS.md`). Если подходящего навыка нет — после успешного выполнения на сервере сохрани универсальную параметризованную версию скрипта в `skills/<название_навыка>.php` (по принципу `runProcessor` -> резервный прямой API). Если существующий навык пришлось доработать — обнови файл в `skills/`.

## 5. Протокол отправки кода на сервер через `curl.exe`
Выполняй код на сервере **напрямую из памяти без создания временных PHP-файлов на диске**, передавая код через стандартный поток ввода (`code@-`):

```powershell
@'
// Чистый PHP-код для MODX (без открывающего тега <?php)
\$modx->cacheManager->refresh();
echo "Готово";
'@ | curl.exe -s -X POST "<API_URL>" -H "X-Api-Token: <API_TOKEN>" -H "X-Api-User: <API_USER>" --data-urlencode "code@-" -o request.json
```

1. Прочитай полученный JSON-ответ из файла `request.json`.
2. Если `"success": false` — исправь код и отправь заново.
3. Если `"success": true` — при необходимости сохрани/обнови универсальный скрипт в `skills/` и выведи пользователю краткий итог из поля `output` (и активного пользователя из поля `user`).

*Примечание: при массовом изменении или удалении ресурсов сначала выполни тестовый прогон (dry-run) с выводом списка объектов через `echo` и запроси подтверждение.*

---

## 6. Ассеты темы: только `assets/<название_темы>/`

Правило проекта: **все стили, скрипты и картинки сайта лежат в `assets/<название_темы>/`**, а не в корне и не в `core/`.

Текущая тема сайта — `auto`:

| Что | Где |
|---|---|
| CSS темы | `assets/auto/css/style.css` |
| JS темы | `assets/auto/js/jquery.min.js`, `assets/auto/js/theme.js` |
| Демо-картинки товаров | `assets/auto/img/products/<product_id>/{1,2,3}.png` |
| Превью товаров | `assets/auto/img/products/<product_id>/small/{1,2,3}.png` |
| Средние/крупные | `assets/auto/img/products/<product_id>/medium/...`, `.../large/...` |
| Статические шаблоны/чанки | `core/elements/templates/auto/...` |

- В шаблонах и чанках ссылки на ассеты строить от корня сайта:
  `{$_modx->config.site_url}assets/auto/css/style.css`, `.../assets/auto/js/theme.js`, `.../assets/auto/img/...`.
- **Не** складывать картинки темы в `assets/images/` или `core/`; **не** подключать сторонние CSS/JS из других папок, если файл относится к теме.
- Для новой темы создавать зеркально: `assets/<theme>/{css,js,img}/` и `core/elements/templates/<theme>/`.
- Перед изменением проверять HTTP-доступность файлов через `curl.exe -s -o NUL -w "%{http_code}" <url>`.

## 7. Базовые сущности miniShop2

Проверка выполняется read-only навыком `skills/inspect_minishop2.php` (доставки, оплаты, производители, связи, опции, галереи, JS/CSS темы). Обновление `image`/`thumb` товара по уже загруженной галерее — `skills/set_product_images.php`.

Проверенное состояние на 2026-12-01:

| Сущность | Таблица | Кол-во / IDs |
|---|---|---|
| Варианты доставки | `modx_ms2_deliveries` | 4: Самовывоз, Курьерская доставка, Почта России, Транспортная компания |
| Способы оплаты | `modx_ms2_payments` | 4: наличные, карта онлайн, банковский перевод, оплата при получении |
| Связь доставок и оплат | `modx_ms2_delivery_payments` | 10 связей |
| Производители | `modx_ms2_vendors` | 8: Bosch, NGK, Gates, KYB, Lemförder, TRW, Brembo, ATE |
| Типы связей товаров | `modx_ms2_links` | 2: «С этим товаром покупают» (`one_to_many`), «Похожие товары» (`many_to_many`) |
| Связи товаров | `modx_ms2_product_links` | 12 |
| Опции | `modx_ms2_options` | 3: `position`, `volume`, `kit` |
| Значения опций товаров | `modx_ms2_product_options` | 24 |
| Привязка опций к категориям | `modx_ms2_category_options` | 7 |
| Галерея товаров | `modx_ms2_product_files` | 108 записей = 9 товаров × 3 фото × 4 размера |

- Товары привязаны к категориям через `parent` (`msProduct.parent` → `msCategory`). Дополнительная таблица `modx_ms2_product_categories` на этом сайте не используется.
- Для добавления/изменения базовых сущностей использовать штатные процессоры miniShop2:
  `settings/delivery/*`, `settings/payment/*`, `settings/vendor/*`, `settings/link/*`, `settings/option/*`, `settings/delivery/payments/*`, `settings/payment/deliveries/*`, `category/option/*`.
- Для галереи использовать процессоры `gallery/upload`, `gallery/update`, `gallery/sort`, `gallery/remove`; после изменения галереи вызывать `msProductData::updateProductImage()` (или навык `set_product_images.php`).
- В miniShop2 4.4.2 зарегистрировано 50 событий `miniShop2`; активная подписка только у плагина `miniShop2` на `msOnChangeOrderStatus`. При прямом изменении статуса заказа вручную вызывать это событие и писать `msorder_update` в журнал.
