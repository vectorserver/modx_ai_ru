# Контекст проекта, элементы и пакеты (сверено с сервером)

> ⚠️ Факты ниже **сверены с реальным сервером** через `most_api.php` (2026-12-10). Перед правкой сверяйся с `skills/siteInfo.php`.
> Проект: **лендинг «Авто из Японии/Кореи/Китая под заказ» (KIOTO CARS)**. Шаблонизатор — Fenom (pdoParser).

## Сервер

- MODX **2.8.9-pl**, PHP **7.4.33**, parser **pdoParser** (Fenom), xPDO 2.x.
- `site_url` = `https://xn----8sbwhcwatje.xn--p1ai/modx-2.8.9-pl/`
- `base_path` = `/var/www/kioto_kars_r_usr/data/www/xn----8sbwhcwatje.xn--p1ai/modx-2.8.9-pl/`
- `core_path` = `<base_path>core/`
- БД: `mysql:kioto_kars_r`.

## Что реально установлено (пакеты)

- **`pdoTools`** (Fenom, `pdoResources`, `pdoMenu`, `pdoCrumbs`, `pdoPage`), **`miniShop2`**, **`MIGX`** (+ `getImageList`), **`FormIt`**, **`AjaxForm`**, **`FetchIt`**, **`phpThumbOn`** (`phpthumbon`), **`modDevTools`**, **`VersionX`**, **`Ace`**.
- **НЕ установлены:** `pThumb` / `phpthumbof`. Превью генерировать сниппетом **`phpthumbon`**.
- Плагины активны: `FormIt`, `AjaxForm`(нет события), `MIGX`, `migxResizeOnUpload`, `miniShop2`, `pdoTools`, `modDevTools`, `VersionX`.

## Текущее состояние элементов (на момент 2026-12-10, «до натяжки»)

- **Шаблонов:** 1 — «Начальный шаблон» (id `1`).
- **Ресурсов:** 1 — «Главная» (id `1`, template `1`, alias `index`).
- **TV:** 0. Кастомных чанков/сниппетов проекта — 0.
- **Пакетные чанки:** `tpl.AjaxForm.example` (id 20), `tpl.FetchIt.example` (id 21), `tpl.ms*` (id 1–19), `fiDefault*` (id 22–25).

## Архитектура лендинга (натяжка `verstka/`)

- **Статика:** `assets/template/{css,js,fonts,img/{brands,cars,favicons,general,reviews,sprites,svg}}` — залита на сервер (125 файлов, ~9.81 МБ).
- **Элементы MODX:** создаются **только на сервере** через `most_api.php` (локального `core/elements/` нет).

## Каталог авто = miniShop2 (с 2026-12-10)

- **msCategory** `2` «Привезённые автомобили» (alias `cars`, шаблон `3 auto.blank`, «голый» — только `{$content}`).
- **msProduct** `3–6` (авто) — поля через **msOption** (`year`, `mileage`, `volume`, `price_range`), фото — `msProductData.image`.
- **msVendor** `1–5` (Toyota, Honda, Mitsubishi, Nissan, Volkswagen) с `logo` = `assets/template/img/brands/*.svg`.
- **Вывод:** секции `auto.cars` и `auto.brands` используют `pdoResources` (НЕ `msProducts`):
  - авто: `pdoResources` + `leftJoin` по `msProductData` и `msProductOption` (по ключам опций), т.к. `msProducts` отдаёт опции массивами;
  - марки: `pdoResources` с `class=msVendor`.
  - Row-шаблоны `tpl.car.row`, `tpl.brand.row` — в **Fenom** (`{$pagetitle}`, `{$year}`, `{$logo}`).
- **Удалено (заменено на miniShop2):** MIGX-конфиги `migx_cars`, `migx_brands`; MIGX-TV `11`, `14`; их значения.
- **Остались MIGX:** `migx_advantages` (TV 10), `migx_video_reviews` (TV 12), `migx_text_reviews` (TV 13) — row-шаблоны в **MODX-синтаксисе `[[+field]]`** (getImageList рендерит через modChunk).

## ⚠️ ЧПУ (Friendly URLs) — блокер уровня nginx (2026-12-10)

- **ЧПУ-адреса вроде `/cars/`, `/cars/honda-insight.html` отдают 404 от nginx** (`server: nginx`, `accept-ranges`, без `X-Powered-By: MODX`) — nginx хостинга **не проксирует произвольные URI в `index.php`**.
- При этом `/` (главная) работает, а `/index.php?q=cars/` даёт 301 → `/cars/` (то есть MODX настроен верно, ломается именно nginx-роутинг).
- **Вывод:** это НЕ решается через `most_api.php` — нужна правка конфигурации nginx хостинга (location `try_files $uri $uri/ /index.php?q=$uri&$args;`) или включение ЧПУ в панели хостинга. Сообщить пользователю.

## Технические ловушки (проверено)
- **TV-настройки (тип text, категория 0):** `1 cfg_city1`, `2 cfg_city2`, `3 cfg_phone`, `4 cfg_phone_link`, `5 cfg_vk`, `6 cfg_tg`, `7 cfg_yt`, `8 cfg_auction`, `9 cfg_metrika`. Привязаны к шаблону `auto.main`.
- **Шаблон:** `auto.main` (id `2`) — `{include 'auto.head'}` + `{$_modx->resource.content}` + header/footer/modals/socials/cookie.
- **Чанки оболочки:** `auto.head`, `auto.header`, `auto.footer`, `auto.socials`, `auto.cookie`.

## Технические ловушки (проверено)

- `skills/readElements.php` и подобные читают **прямые POST-поля**, а шлюз передаёт только `p` → вызывать их напрямую бесполезно, писать разовый `tmp/run_task.php`.
- Формы: `AjaxForm` требует класс `ajax_form` на `<form>`; обработчик — `FormIt`; событие успеха в JS — **`af_complete`**.
- Fenom: `{ignore}` **не работает** — в JS/CSS ставить пробел после `{` и перед `}` (см. `docs/modx-core.md`).
- **MIGX-модель не загружена по умолчанию:** перед работой с `migxConfig` вызвать `$modx->addPackage('migx', MODX_CORE_PATH . 'components/migx/model/')`. Процессоров `migx/migxconfigs/*` на сервере НЕТ → сохранение через прямой xPDO + `OnMIGXConfigSave` + `logManagerAction`.
- **MIGX-TV: `input_properties` НЕ пустой!** Для работы MIGX в админке и в `getImageList` TV должен иметь `input_properties = {"configs":"<имя конфига>"}`. Задаётся через процессор `element/tv/update` полем **`inopt_configs`** = имя конфига. Если `input_properties` пуст — вкладки/колонки в админке пустые, а `getImageList` возвращает пусто.
- **`getImageList` использует параметр `tvname`, НЕ `tv`:** `{'getImageList' | snippet : ['tvname' => 'migx_advantages', 'tpl' => 'tpl.advantage.row']}`.
- **row-шаблоны MIGX (`tpl.*.row`) — ТОЛЬКО MODX-синтаксис `[[+field]]`**, НЕ Fenom! `getImageList` рендерит строки через `modChunk::process()` (MODX-парсер). Fenom `{$field}` остаётся неподставленным. Внутри row-чанка доступны `[[++site_url]]`, `[[*cfg_tg]]` и `[[+field]]`; условия — `[[+x:notempty=`...`]]`.
- **TV-значения ресурса сохраняются только если в `resource/update` передан непустой параметр `tvs`** (триггер `saveTemplateVariables()`). Без него `tv{id}` игнорируются.
- **Настройки `system/setting/*`:** реальный путь процессоров — `system/settings/{create,update,remove}` (множественное число!). Через `system/setting/update` — ошибка «Processor ... does not exist».
- **`resource/update` требует `context_key`** в данных, иначе падает `getAliasPath()` → `Call to a member function getOption() on null` (modresource.class.php:990).
- **Fenom-настройки:** `pdotools_fenom_parser=1`, `pdotools_fenom_modx=1`, `pdotools_fenom_default=1` — включены (были выключены).
- Превью: `{'phpthumbon' | snippet : ['input' => $img, 'options' => 'w=400&h=300&zc=1']}`.

## Созданные элементы (Этапы 1–6, 2026-12-10)

- **Шаблон:** `auto.main` (id 2).
- **TV-настройки (text):** `1 cfg_city1`, `2 cfg_city2`, `3 cfg_phone`, `4 cfg_phone_link`, `5 cfg_vk`, `6 cfg_tg`, `7 cfg_yt`, `8 cfg_auction`, `9 cfg_metrika`.
- **MIGX-конфиги:** `1 migx_advantages`, `3 migx_video_reviews`, `4 migx_text_reviews` (см. `docs/migx_configs.md`).
- **MIGX-TV (тип `migx`):** `10 migx_advantages`, `12 migx_video_reviews`, `13 migx_text_reviews`.
- **Чанки оболочки:** `auto.head`, `auto.header`, `auto.footer`, `auto.modals`, `auto.socials`, `auto.cookie`, `auto.scripts`.
- **Чанки секций:** `auto.hero`, `auto.advantages`, `auto.lines`, `auto.cars`, `auto.brands`, `auto.mission`, `auto.stages`, `auto.reviews`, `auto.sections`.
- **Row-шаблоны MIGX:** `tpl.advantage.row`, `tpl.car.row`, `tpl.video-review.row`, `tpl.text-review.row`, `tpl.brand.row`.
- **Формы:** `tpl.form.feedback` (вопрос специалисту), `tpl.form.calculate` (расчёт стоимости).
- **Ресурс:** `1` «Главная» на шаблоне `auto.main`, контент `{'auto.sections' | chunk}`.
- **Статика:** `assets/template/` (заливает пользователь, см. `docs/template-assets.md`).
