# Контекст проекта, БД miniShop2 и пакеты

## Структура сайта (снимок на 2026-12-01)
- **Ресурсы:** Главная (`1`, шаблон `auto.home` ID 6), Каталог (`2`), Двигатель/Подвеска/Тормоза (`3/4/5`), Товары (`6–14`), Корзина (`15`), Заказ (`16`).
- **Элементы:** шаблоны `auto.*` (`2–6`), чанки `auto.*` (`52–57`), сниппет `auto.tv` (`31`), TV `vendor, sku, compatibility, material, warranty` (`1–5`).
- **Ассеты:** `assets/auto/css/style.css`, `assets/auto/js/{jquery.min.js,theme.js}`, `assets/auto/img/products/<id>/{1,2,3}.png` (`small/`, `medium/`, `large/`), статика в `core/elements/templates/auto/...`.

## База данных и специфика miniShop2 (v4.4.2)
- **Процессоры MS2:** `settings/{delivery,payment,vendor,link,option}/*`, `category/option/{add,update,activate}`, `gallery/{upload,update,sort,remove}`. Для заказов подключать `modprocessor.class.php`.
- **Заказы:** `modx_ms2_order_addresses` старой схемы (без `order_id`, связь через `modx_ms2_orders.address`). При смене статуса вручную вызывать `msOnChangeOrderStatus` и писать `msorder_update` в лог.
- **Справочники БД:**
    - Доставки (4): Самовывоз (0 ₽), Курьер (350 ₽), Почта (450 ₽), ТК (600 ₽); Оплаты (4): наличные, карта онлайн, банковский перевод, при получении (10 связей).
    - Производители (8): Bosch, NGK, Gates, KYB, Lemförder, TRW, Brembo, ATE.
    - Связи (2): «С этим товаром покупают» (`one_to_many`), «Похожие товары» (`many_to_many`).
    - Опции (3): `position`, `volume`, `kit` (24 значения, 7 привязок к категориям). Товары привязаны к категориям только через `parent` (`modx_ms2_product_categories` пуста).
- **Тест корзины:** POST `/assets/components/minishop2/action.php` (`ms2_action=cart/add`, `id`, `count`, `options=[]`, `ctx=web`) с cookie-сессией.

## Пакеты и EncryptedVehicle
- **Установлены:** `pdotools-2.14.0-pl`, `minishop2-4.4.2-pl`, `ace-1.9.14-pl`, `ajaxform-1.2.2-pl`, `tickets-1.14.1-pl` (`Jevix`), `phpthumbon-1.3.5-beta2`, `msfieldsmanager`, `mspre`, `msync`.
- **EncryptedVehicle:** `office-1.9.5-pl` и `yandexmarket2` зашифрованы (`sha256(username . api_key . http_host)`). Ловушка: `modstore` отдаёт валидный XML `<key>` даже без авторизации — всегда проверять реальную установку (`dry_run=1&install=1&backup=1`). Обход защиты запрещён.
