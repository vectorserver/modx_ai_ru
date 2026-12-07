# Контекст проекта, БД miniShop2 и пакеты

> ⚠️ Факты ниже **сверены с реальной БД** (проверяй `siteInfo.php` перед правкой — ID могли измениться).

## Структура сайта (проверено 2026-12-07)

- **Шаблоны (`modTemplate`):**
  - `1` — «Начальный шаблон» (не трогать).
  - `2` — `auto.home` (главная, ресурс `1`).
  - `3` — `auto.category` (каталог и категории, ресурсы `2–7`, `22`).
  - `4` — `auto.product` (товары, ресурсы `8–21`).
- **Ресурсы:**
  - `1` — Главная (`modDocument`, шаблон `2`).
  - `22` — Каталог (`msCategory`, шаблон `3`, parent `0`).
  - `2–7` — категории (`msCategory`, parent `22`): Двигатель, Подвеска, Тормозная система, Кузов, Электрика, Фильтры.
  - `8–21` — товары (`msProduct`, шаблон `4`, parent `2–7`). Все `hidemenu=1`.
  - Ресурсов «Корзина»/«Заказ» (15/16/17) **не существует** — ссылки `{15 | url}` в футере ведут на товары. При доработке создать отдельные ресурсы.
- **Чанки (`modChunk`, категория `0`):** `60` `auto.head`, `61` `auto.header`, `62` `auto.footer`, `63` `auto.product-card`, `64` `auto.category-card`, `65` `tpl.menu.outer`, `66` `tpl.menu.row`, `67` `tpl.menu.row.active`, `68` `tpl.category.row`, `69` `tpl.product.row`.
- **TV (`modTemplateVar`):** `1` `vendor`, `2` `sku`, `3` `compatibility`, `4` `material`, `5` `warranty`. Привязаны ко всем шаблонам `1–4`. **Значения у товаров пустые** (кроме артикула — он в поле `msProductData.article`, не в TV).
- **Сниппеты проекта:** `63` `auto.products`, `64` `auto.home_categories`, `65` `auto.home_products` (проверь актуальность перед использованием).
- **Ассеты:** `assets/auto/css/style.css`, `assets/auto/js/{jquery.min.js,theme.js}`. Должны существовать **на сервере** (см. `modx-core.md`, раздел «Ассеты сайта»).

## База данных и специфика miniShop2 (v4.4.2)

- **Поля товара (miniShop2) — НЕ TV!** Цена/артикул/старая цена лежат в `msProductData`: `price`, `old_price`, `article`, `weight`, `vendor`, `made_in`. В Fenom доступны как `{$_modx->resource.price}`, `{$_modx->resource.article}` и т.д. (плагин miniShop2 подмешивает их в ресурс на `OnLoadWebDocument`).
- **`{$_modx->resource.vendor}` — это ID производителя (число), не название.** Справочник `msVendor` **пуст** (нет записей). Название производителя в шаблоне брать из `{$vendor_name}` (в msProducts) или не выводить.
- **Категории товаров:** товары привязаны к категориям **только через `parent`**; таблица `modx_ms2_product_categories` пуста. Поэтому `pdoResources parents=... class=msCategory` вернёт и товары — фильтруй `class_key` (см. `modx-core.md`).
- **Процессоры MS2:** `settings/{delivery,payment,vendor,link,option}/*`, `category/option/{add,update,activate}`, `gallery/{upload,update,sort,remove}`. Для заказов подключать `modprocessor.class.php`.
- **Заказы:** `modx_ms2_order_addresses` старой схемы (без `order_id`, связь через `modx_ms2_orders.address`). При смене статуса вручную вызывать `msOnChangeOrderStatus` и писать `msorder_update` в лог.
- **Справочники БД:**
    - Доставки (4): Самовывоз (0 ₽), Курьер (350 ₽), Почта (450 ₽), ТК (600 ₽); Оплаты (4): наличные, карта онлайн, банковский перевод, при получении (10 связей).
    - Опции (3): `position`, `volume`, `kit` (24 значения, 7 привязок к категориям).
- **Корзина на фронте:** форма `<form class="ms2_form" method="post">` с `<button name="ms2_action" value="cart/add">`, скрытыми `id` и `count`. Требует подключённого jQuery + `default.js` (их регистрирует плагин miniShop2 на `OnLoadWebDocument`).
- **Тест корзины (API):** POST `/assets/components/minishop2/action.php` (`ms2_action=cart/add`, `id`, `count`, `options=[]`, `ctx=web`) с cookie-сессией.

## Пакеты и EncryptedVehicle

- **Установлены:** `pdotools-2.14.0-pl`, `minishop2-4.4.2-pl`, `ace-1.9.14-pl`, `ajaxform-1.2.2-pl`, `tickets-1.14.1-pl` (`Jevix`), `phpthumbon-1.3.5-beta2`, `msfieldsmanager`, `mspre`, `msync`.
- **Fenom:** `pdotools_fenom_default=1`, `pdotools_fenom_parser=1`, `pdotools_fenom_modx=1`, `pdotools_fenom_php` — **выключен** (php-акцессор недоступен, `{$.php...}` не работает).
- **EncryptedVehicle:** `office-1.9.5-pl` и `yandexmarket2` зашифрованы (`sha256(username . api_key . http_host)`). Ловушка: `modstore` отдаёт валидный XML `<key>` даже без авторизации — всегда проверять реальную установку (`dry_run=1&install=1&backup=1`). Обход защиты запрещён.
