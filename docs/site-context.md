# Контекст сайта: ЕВРАЗ — Социальные инвестиции (social.evraz.com)

> ⚠️ Факты ниже **сверены с реальным сервером** 2026-12-19 через `most_api.php` (`skills/siteInfo.php` + read-only разведка `tmp/run_task.php`).
> Перед правкой сверяйся с `skills/siteInfo.php` (и реальным API), ID и настройки могли измениться.
> Проект: **корпоративный социальный сайт ЕВРАЗ** — «ЕВРАЗ — Социальные инвестиции» (грантовый конкурс, проекты, новости, медиа, личный кабинет, заявки).

## Сервер и окружение

- MODX **2.8.9-pl**, PHP **7.4.33**, parser **pdoParser** (xPDO 2.x).
- `site_url` = `https://social.evraz.com/`
- `base_path` = `/var/www/social_evraz_usr/data/www/social.evraz.com/`
- `core_path` = `<base_path>core/`
- БД: `mysql:social_evraz`
- Контексты: `web`, `mgr`.
- Шлюз: `API_URL=https://social.evraz.com/most_api.php`, `API_USER=admin_ai` (ID 31143).
- **Сайт закрыт HTTP Basic Auth:** без авторизации корень отдаёт `401 Authorization Required` (nginx). С логином/паролем из `BASIC_USER`/`BASIC_PASS` (`url.txt`) — `200`, `Content-Type: text/html; charset=UTF-8`, ~81 КБ, `<title>ЕВРАЗ - Социальные инвестиции</title>`.
- В настройках `server_protocol=http`, хотя `site_url` — `https://`. Ссылки строить от `site_url`.

## Пакеты (modx_transport_packages)

- **pdoTools** `2.14.1-pl` (ранее `2.14.0-pl`), **MIGX** `3.0.2-beta1`, **MigxPageConfigurator** `2.6.9-pl`, **StaticElementsLive** `1.0.1-beta`.
- **FormIt** `4.2.7-pl`, **AjaxForm** `1.2.2-pl` (+ `1.1.9-pl`), **AjaxSnippet** `1.1.1-pl`.
- **ClientConfig** `2.5.0-pl`, **Tickets** `1.14.0-pl`, **Office**, **HybridAuth** `7.x`-зависимость (`guzzle7-7.8.2-pl`), **Collections**.
- **Fred** `3.2.2-pl` (в таблице `installed = null`), `fredrtetinymce-1.4.3-pl` (`installed = null`).
- **phpThumbOf** `1.4.0-pl`, **pThumb** `2.3.3-pl`, **Resizer** `1.0.1-pl`, **Jevix** `1.3.2-pl`, **LikeDislike** `1.0.3-rc1` (`installed = null`).
- **VersionX** `3.3.0-pl`, **modDevTools** `1.4.0-pl`, **Ace** `1.9.12-pl`, **CKEditor** `1.4.7-ce`, **TinyMCE RTE**, **FrontendManager** `1.1.0-beta`, **BackupMODX** `3.1.3-pl`, **Console** `2.2.3-pl`, **modalConsole** `1.1.3-pl` (`installed = null`), **UpgradeMODX** `2.3.8-pl`.
- **miniShop2:** таблицы (`modx_ms2_products`, `modx_ms2_orders` и др.) и namespace есть, ресурс `2790` имеет `class_key=msCategory`, но **плагин `miniShop2` (id 25) отключён**, пакет в transport-списке отсутствует. Как активный магазин не использовать.
- **mSearch2** (id 27), **mspre** (id 34), **StercSEO** (id 10) — плагины отключены.

## Масштаб

- Ресурсов: **5511**, шаблонов: **30**, чанков: **222**, сниппетов: **151**, плагинов: **48**, TV: **47**, пользователей: **31 132**.
- Ресурсы по шаблонам (топ): `5 GRANT` — 3685, `11 MEDIA_ITEM` — 755, `21 konkurs_Ticket` — 491, `9 NEWS_ITEM` — 433, `13 EXPERTS` — 46, `6 GRANT CATEGORY` — 32, `1 INNER` — 26, `0` — 15, `22 lk` — 5, `17 INNER_LONGTITLE` — 3, `25 konkurs_Grade` — 3; остальные — по 1–2.

## Ключевые настройки

| Ключ | Значение |
| :--- | :--- |
| `site_name` | `ЕВРАЗ - Социальные инвестиции` |
| `friendly_urls` | `1` |
| `use_alias_path` | `1` |
| `container_suffix` | `/` |
| `pdotools_fenom_parser` | **`0`** (Fenom-парсер выключен!) |
| `pdotools_fenom_modx` | `1` |
| `pdotools_fenom_default` | `1` |
| `pdotools_fenom_php` | пусто (PHP-акцессор выключен) |
| `mail_use_smtp` | `1` |
| `mail_smtp_auth` | `1` |
| `emailsender` | `social.noreply_ext@evraz.com` |
| `error_page` | `7` (404) |
| `unauthorized_page` | `6` (403) |
| `cache_handler` | `xPDOFileCache` |
| `session_handler_class` | `modSessionHandler` |
| `static_elements_automate_templates` | `1` |
| `static_elements_automate_chunks` | `1` |
| `static_elements_automate_snippets` | `1` |
| `static_elements_automate_plugins` | `1` |
| `static_elements_default_mediasource` | `1` |
| `clientconfig.admin_groups` | `Administrator` |

### ⚠️ Fenom / синтаксис

- **`pdotools_fenom_parser=0`** — Fenom к контенту/шаблонам НЕ применяется. Текущая тема написана на **MODX-синтаксисе**: `[[$Head]]`, `[[$Navbar]]`, `[[*content]]`, `[[pdoResources? &parents=`10` ...]]`, `[[#9.content]]`, `[[++site_email]]`.
- Правила Fenom из `docs/skills-registry.md` / `docs/modx-core.md` (фильтры `|chunk`, `{ignore}`, `{$var}`) к этому сайту **без включения `pdotools_fenom_parser` не применять**.
- В шаблонах можно использовать `[[!pdoResources? ...]]` (с восклицательным знаком — некэшируемый вызов сниппета).

## Основные ресурсы

Корневые (меню `menuindex`):

| ID | pagetitle | alias | шаблон | примечание |
| ---: | :--- | :--- | ---: | :--- |
| 1 | Главная | `index` | 4 MAIN | главная |
| 13189 | Личный кабинет | `lk` | 22 lk | |
| 8 | О программе | `about` | 17 INNER_LONGTITLE | `published=0` |
| 20 | Грантовый конкурс | `grant` | 15 GRANT MAIN | |
| 10 | Новости | `news` | 8 NEWS | `CollectionContainer` |
| 12 | Детский Форсайт | `childrens-foresight` | 1 INNER | |
| 11 | Пресса | `press` | 1 INNER | |
| 16 | Партнеры | `partners` | 1 INNER | |
| 15 | Обучающие материалы | `teaching-materials` | 1 INNER | `modWebLink` |
| 3 | Технические страницы | `технические-страницы` | 1 INNER | |
| 2765 | Хлам временный | `xlam-vremennyij` | 0 | `published=0` |
| 12151 | География программы | `geografiya-programmyi` | 19 GEO_MAIN | |
| 13508 | sendMailTEST | `sendmailtest` | 0 | тестовая |
| 9730 | О программе | `o-evraze` | 17 INNER_LONGTITLE | |
| 9 | Проекты | `projects` | 1 INNER | |
| 14 | Медиа | `media` | 18 MEDIA_MAIN | |
| 17 | Волонтёрство | `volunteering` | 26 volunteering | |
| 18 | Контакты | `contact` | 1 INNER | |

Дочерние разделы:

- `9 Проекты` → `2768 ЕВРАЗ – городу`, `2769 ЕВРАЗ – детям`, `2770 ЕВРАЗ – спорту` (шаблон 1).
- `20 Грантовый конкурс` → `2787 Участники конкурса` (12), `2788 Новости` (`modWebLink`, шаблон 8), `2789 Экспертный совет` (13), `2840 Обучающие материалы` (1), `9504 Контакты` (1), `9507 О конкурсе` (17) и др. (всего 8).
- `2789 Экспертный совет` → `2790 Урал` (`class_key=msCategory`, шаблон 6 GRANT CATEGORY).
- `10 Новости` → **433** ресурса с шаблоном `9 NEWS_ITEM`.
- `14 Медиа` → `2773 Фотографии` (`CollectionContainer`, шаблон 10), `2781 Видео` (`CollectionContainer`, шаблон 10).
- `17`, `18`, `12`, `11`, `16` — дочерних ресурсов нет (контент в самих страницах).

## Шаблоны (`modTemplate`)

| ID | Название | Файл (статический) | Назначение |
| ---: | :--- | :--- | :--- |
| 1 | INNER | `/assets/themes/evraz/templates/inner.template.tpl` | внутренняя страница |
| 2 | Bootstrap | `.../bootstrap.template.tpl` | |
| 3 | FredTemplate | — (не статический) | Fred |
| 4 | MAIN | `.../main.template.tpl` | главная |
| 5 | GRANT | `.../grant.template.tpl` | шаблон конкурса |
| 6 | GRANT CATEGORY | `.../grant-category-filter.template.tpl` | категория конкурса |
| 7 | INNER_NOT_BREADCRUMB | `.../inner_not_breadcrumb.template.tpl` | |
| 8 | NEWS | `.../news.template.tpl` | список новостей |
| 9 | NEWS_ITEM | `.../news_item.template.tpl` | новость |
| 10 | MEDIA | `.../media.template.tpl` | медиа |
| 11 | MEDIA_ITEM | `.../media_item.template.tpl` | элемент медиа |
| 12 | GRANT CATEGORY FILTER | `.../grant-category-filter.template.tpl` | фильтр конкурса |
| 13 | EXPERTS | `.../experts.template.tpl` | эксперты |
| 14 | EDUCATION_ITEM | `.../education_item.template.tpl` | обучающие материалы |
| 15 | GRANT MAIN | `.../grant-main.template.tpl` | главная конкурса |
| 16 | CONTACTS | `.../contacts.template.tpl` | контакты |
| 17 | INNER_LONGTITLE | `.../inner_longtitle.template.tpl` | |
| 18 | MEDIA_MAIN | `.../media_main.template.tpl` | медиа (главная) |
| 19 | GEO_MAIN | `.../geo_main.template.tpl` | география программы |
| 20 | MEDIA_OM | `.../mediaOM.template.tpl` | |
| 21 | konkurs_Ticket | `.../konkurs_ticket.template.tpl` | заявка |
| 22 | lk | `.../lk.template.tpl` | личный кабинет |
| 23 | lk_auth | `.../lk_auth.template.tpl` | авторизация ЛК |
| 24 | konkurs_ParentTicket | `.../konkurs_ParentTicket.template.tpl` | |
| 25 | konkurs_Grade | `.../konkurs_Grade.template.tpl` | оценки |
| 26 | volunteering | `.../volunteering.template.tpl` | волонтёрство |
| 27 | Пустой шаблон | `core/components/migxpageconfigurator/elements/templates/empty.tpl` | MigxPageConfigurator |
| 28 | Вывод содержимого | `core/components/migxpageconfigurator/elements/templates/base.tpl` | MigxPageConfigurator |
| 29 | Контакты | — | MigxPageConfigurator |
| 30 | site_off | `.../site_off.template.tpl` | |

- `MAIN` (4) подключает `[[$Head]]`, `[[$Navbar]]`, выводит новости через `[[pdoResources? &parents=`10` &limit=`5` &tpl=`news_item` &includeTVs=`img_page,tags` &includeContent=`1` &tvFilters=`tags!=%грантыевраза%`]]`, блок медиа, проекты через `[[#9.content]]`, `[[$Footer]]`.
- `INNER` (1): `[[$Head]]`, `[[$Navbar]]`, `[[$Crumbs]]`, `[[*content:localizator_content]]`, `[[$Footer]]`.
- `INNER_LONGTITLE` (17) — аналогично, с longtitle.

## Ключевые чанки (`modChunk`, все статические)

| ID | Имя | Файл |
| ---: | :--- | :--- |
| 20 | Head | `assets/themes/evraz/chunks/head.chunk.tpl` |
| 21 | Navbar | `assets/themes/evraz/chunks/navbar.chunk.tpl` |
| 22 | Footer | `assets/themes/evraz/chunks/footer.chunk.tpl` |
| 23 | Content | `assets/themes/evraz/chunks/content.chunk.tpl` |
| 24 | Crumbs | `assets/themes/evraz/chunks/crumbs.chunk.tpl` |
| 135 | scripts | `assets/themes/evraz/chunks/scripts.chunk.tpl` |
| 51 | migx_slider | `assets/themes/evraz/chunks/migx_slider.chunk.tpl` |
| 52 | migx_slider__item | `assets/themes/evraz/chunks///migx_slider__item.chunk.tpl` |
| 134 | migx_slider__nav | `assets/themes/evraz/chunks///migx_slider__nav.chunk.tpl` |
| 59 | news_item | `assets/themes/evraz/chunks/news_item.chunk.tpl` |
| 98 | project_item | `assets/themes/evraz/chunks/-/project_item.chunk.tpl` |
| 116 | grant_menu | `assets/themes/evraz/chunks/-/grant_menu.chunk.tpl` |
| 124 | main-grant__banner | `assets/themes/evraz/chunks/main-grant__banner.chunk.tpl` |
| 207 | main-grant__tabs | `assets/themes/evraz/chunks/main-grant__tabs.chunk.tpl` |
| 50 | search_widget | `assets/themes/evraz/chunks/search_widget.chunk.tpl` |
| 49 | social_widget | `assets/themes/evraz/chunks//social_widget.chunk.tpl` |
| 223 | accordion_wrap | `assets/themes/evraz/chunks/accordion_wrap.chunk.tpl` |
| 224 | accordion_item | `assets/themes/evraz/chunks/accordion_item.chunk.tpl` |
| 92 | media_item | `assets/themes/evraz/chunks/media_item.chunk.tpl` |
| 130 | media_item_category | `assets/themes/evraz/chunks/media_item_category.chunk.tpl` |
| 107 | expert_item | `assets/themes/evraz/chunks/expert_item.chunk.tpl` |
| 112 | docs_item | `assets/themes/evraz/chunks/docs_item.chunk.tpl` |
| 113 | education_item | `assets/themes/evraz/chunks/education_item.chunk.tpl` |
| 133 | geo_item_prog | `assets/themes/evraz/chunks/geo_item_prog.chunk.tpl` |
| 206 | form_builder | `assets/themes/evraz/chunks/concurs-parent/form_builder.chunk.tpl` |

- `Footer` использует настройки ClientConfig: `[[++site_email]]`, `[[++soc.vk]]`, `[[++soc.instagram]]` и т.п.
- `Content` (23): `<h3>[[*pagetitle]]</h3><article>[[*content:localizator_content]]</article>`.
- В `static_file` встречаются двойные слэши и `/-/` (`chunks///...`, `chunks/-/...`) — путь из БД не нормализовать, брать как есть.

## Ключевые сниппеты (`modSnippet`)

| ID | Имя | Категория | Примечание |
| ---: | :--- | ---: | :--- |
| 27 | pdoResources | 6 (pdoTools) | основной вывод списков |
| 28 | pdoUsers | 6 | |
| 29 | pdoCrumbs | 6 | |
| 33 | pdoPage | 6 | пагинация |
| 34 | pdoMenu | 6 | меню |
| 6 | getImageList | 4 (MIGX) | вывод MIGX-TV |
| 41 | FormIt | 17 | обработчик форм |
| 40 | AjaxForm | 16 | AJAX-формы |
| 150 | AjaxSnippet | 58 | |
| 65 | phpthumbon | 0 | превью |
| 71 | msProducts | 31 | miniShop2 отключён |
| 82 | mSearch2 | 34 | плагин отключён |
| 123 | getTickets | 51 | Tickets |
| 125 | getComments | 51 | |
| 60 | LikeDislike | 22 | |
| 108 | detectmobilebrowsers | 0 | в `class` у `<body>` в MAIN/INNER |
| 85 | FirstChildRedirect | 36 | |
| 68 | dateRU | 0 | |
| 70 | getForm | 2 | getTables |
| 2 | getTable | 2 | getTables |
| 3 | getTabs | 2 | getTables |
| 138 | getTree | 2 | getTables |
| 129 | apply_now_add | 48 | Office |
| 139 | konkurs_now_add | 48 | Office |
| 143 | judiciary_ticket | 48 | Office |
| 152 | getStaticSection | 59 | MigxPageConfigurator |
| 151 | getParsedConfigPath | 59 | MigxPageConfigurator |
| 148 | fenom_block | 0 | |

- Всего сниппетов 151 (полный список — `siteInfo.php` / SQL).

## Плагины (`modPlugin`)

**Активные (disabled=0):**

- `7 pdoTools` — `OnMODXInit`, `OnSiteRefresh`, `OnWebPagePrerender`.
- `21 ClientConfig` — `OnHandleRequest`, `OnMODXInit`, `pdoToolsOnFenomInit` (публикует `cgSetting` в `$modx->config`).
- `4 MIGX` — `OnDocFormPrerender`, `OnTVInputPropertiesList`, `OnTVInputRenderList`.
- `6 migxResizeOnUpload` — `OnFileManagerUpload`.
- `51 MigxPageConfigurator` — `OnBeforeDocFormSave`, `OnCacheUpdate`, `OnContextSave`, `OnDocFormDelete`, `OnDocFormSave`, `OnHandleRequest`, `OnLoadWebDocument`, `OnMODXInit`, `OnResourceUndelete`, `pdoToolsOnFenomInit`.
- `60 StaticElementsLive` — `OnBeforeChunkFormSave`, `OnBeforePluginFormSave`, `OnBeforeSnipFormSave`, `OnBeforeTempFormSave`, `OnChunkFormDelete`, `OnChunkFormPrerender`, `OnManagerPageBeforeRender`, `OnManagerPageInit`, `OnPluginFormDelete`, `OnPluginFormPrerender`, `OnSnipFormDelete`, `OnSnipFormPrerender`, `OnTempFormDelete`, `OnTempFormPrerender`.
- `17 FormIt` — `OnManagerPageBeforeRender`.
- `50 AjaxSnippet` — `OnLoadWebDocument`.
- `9 Collections` — `FredBeforeRender`, `FredOnBeforeGetResourceTree`, `OnBeforeDocFormSave`, `OnBeforeEmptyTrash`, `OnDocFormPrerender`, `OnDocFormRender`, `OnManagerPageBeforeRender`, `OnManagerPageInit`, `OnResourceBeforeSort`, `OnResourceDuplicate`.
- `11 Fred` — `OnBeforeDocFormSave`, `OnDocFormPrerender`, `OnDocFormSave`, `OnLoadWebDocument`, `OnManagerLogin`, `OnManagerPageBeforeRender`, `OnMODXInit`, `OnTemplateRemove`, `OnTVInputPropertiesList`, `OnTVInputRenderList`, `OnWebLogin`, `OnWebPagePrerender`.
- `23 VersionX` — `FredOnFredResourceSave`, `OnChunkFormPrerender`, `OnChunkFormSave`, `OnDocFormPrerender`, `OnDocFormSave`, `OnMODXInit`, `OnPluginFormPrerender`, `OnPluginFormSave`, `OnSiteRefresh`, `OnSnipFormPrerender`, `OnSnipFormSave`, `OnTempFormPrerender`, `OnTempFormSave`, `OnTVFormPrerender`, `OnTVFormSave`.
- `40 Office` — `OnHandleRequest`, `OnManagerPageBeforeRender`; `42 officeAuth`, `41 officeProfile`.
- `44 Tickets` — `OnDocFormSave`, `OnEmptyTrash`, `OnLoadWebDocument`, `OnPageNotFound`, `OnResourceDuplicate`, `OnSiteRefresh`, `OnUserSave`, `OnWebPageComplete`, `OnWebPagePrerender`.
- `55 frontendmanager` — `OnBeforeManagerPageInit`, `OnWebPagePrerender`.
- `37 modDevTools`, `19 likeDislikePlugin`, `48 contentTopdf`, `29 phpThumbOfCacheManager`, `61 ExportProjectsButton`, `59 Ace`, `58 CKEditor`, `22 TinyMCE Rich Text Editor`.

**Отключены (disabled=1):** `25 miniShop2`, `27 mSearch2`, `34 mspre`, `10 StercSEO`, `33 Collections_filters`, `12 FredAceIntegration`, `14 FredCropper`, `15 FredFAEditor`, `13 FredRTETinyMCE`, `39 HybridAuth`, `5 MIGXquip`, `24 ResizeOnUploadPhpthumbon`, `53 SecretAccess Plugin`, `26 bs_pixel`, `32 createMEDIA`, `28 debugParser`, `38 exportProjects`, `43 extraExt`, `30 hitsViews`, `36 modxMinifyCacheClear`, `35 sourceData_plugin`, `45 ticketUploadImage`, `20 tmRefresh`, `31 turboPages`.

## TV (`modTemplateVar`, 47 шт.)

Ключевые:

| ID | Имя | Тип | Шаблоны | Назначение |
| ---: | :--- | :--- | :--- | :--- |
| 8 | slider | migx | 1,4,5,6,7,12,15,16,17,18,22,23 | слайдер |
| 10 | slider_2 | migx | те же | слайдер 2 |
| 70 | accordion | migx | 1–25 | аккордеон |
| 1 | img_page | image | 1–18,20,22,23 | картинка страницы |
| 20 | img_page_hd | image | 1–18,20,22–24 | картинка 16:9 |
| 9 | tags | autotag | 5,9,11,14 | теги |
| 24 | tags_geo | autotag | 5,9,11,14 | теги географии |
| 11 | date | date | — | дата |
| 13 | direction | text | 9 | направление |
| 14 | education_file | file | 14 | файл/YouTube |
| 21 | media_category | autotag | 11 | категория медиа |
| 23 | media_category_cover | image | 11 | обложка категории |
| 12 | migx_img_list | migx | 9 | список медиа |
| 3 | city_page | resourcelist | 5,6,9,12,14,15 | регион |
| 17 | grant_city | text | 5,6,12 | город |
| 7 | grant_org | text | 5,6,12 | организация |
| 15 | grant_result | migx | 5,6,12 | результаты проекта |
| 5 | grant_vinner | listbox | 5,6,12 | победитель |
| 4 | grant_voteoff | listbox | 5,6,12 | голосование вкл/выкл |
| 6 | grant_votes | number | 5,6,12 | голоса |
| 16 | grant_year | number | 5,6,12 | год |
| 18 | grant_contacts | migx | 16 | контакты |
| 49 | FORM_DATA_JSON | textarea | 21 | данные формы заявки |
| 61 | FORM_KEYS_JSON | migx | 21,24 | ключи полей формы |
| 63 | FORM_TPL | listbox | 21,24 | тип формы |
| 58 | ticket_status | listbox | 21 | статус заявки |
| 62 | ticket_comment | migx | 21 | комментарий модератора |
| 68 | ticket_judiciary | migx | 21 | история оценок экспертов |
| 60 | EXCEL_FORM_KEYS | textarea | 24 | поля формы для Excel |
| 64 | GRADE_GROUPS | textarea | 24 | оценочные группы |
| 65 | CRITERIA_LIST | migx | — | список критериев |
| 73 | contacts | migx | 29 | способы связи и адреса |
| 72 | mpc_config | migx | 27,28 | конфигурация страницы (MPC) |

- Полный список 47 TV — через `siteInfo.php` / SQL.

## ClientConfig (класс `cgSetting`, таблица `modx_clientconfig_setting`)

Настройки лежат **не в `modSystemSetting`**; плагин `ClientConfig` (id 21) публикует их в `$modx->config`. В шаблонах доступны как `[[++<key>]]` (Fenom на сайте выключен).

| ID | key | label | value |
| ---: | :--- | :--- | :--- |
| 1 | `soc.insta` | Ссылка на группу Instagram | (пусто) |
| 2 | `soc.fb` | Ссылка на группу Fb | (пусто) |
| 3 | `soc.vk` | Ссылка на группу Vk | `https://vk.com/` |
| 4 | `soc.youtube` | Ссылка на канал YouTube | `https://www.youtube.com/playlist?list=PLsehFrUhq4tUJYhGu5_FAW274hP_HYl6r` |
| 5 | `logo_header` | Логотип в шапке | `themes/evraz/images/logo_invest_header_new.png` |
| 6 | `logo_footer` | Логотип в подвале | `themes/evraz/images/logo_invest_header_new.png` |
| 7 | `logo_slogan` | Слоган рядом с лого | `СОЦИАЛЬНЫЕ ИНВЕСТИЦИИ` |
| 8 | `site_email` | e-mail сайта | `social@evraz.com` |
| 9 | `FORM_KEYS_JSON` | Поля формы по умолчанию для конкурса | большой MIGX-JSON полей заявки (не перезаписывать без бэкапа) |

- Управление: `skills/clientConfig.php` (процессоры `mgr/settings/{create,update,remove}` с `processors_path` `core/components/clientconfig/processors/`).

## Статика и StaticElementsLive

- Тема: `assets/themes/evraz/` — **700 файлов** (`templates/`, `chunks/`, `css/`, `js/`, картинки).
- Статических шаблонов: **26 из 30**, статических чанков: **94** (в т.ч. 93 чанка темы), статических сниппетов/плагинов — проверять отдельно.
- `StaticElementsLive` (плагин 60) активен: синхронизирует статические элементы с файлами; при правке файлов на диске/элементов нужно очищать кэш (`$modx->cacheManager->refresh()` и при необходимости `core/cache/`).
- `static_elements_automate_templates/chunks/snippets/plugins = 1`.

**⚠️ Отсутствующие файлы статических чанков (11 шт.):**

| ID | Имя | Ожидаемый файл |
| ---: | :--- | :--- |
| 17 | `tpl.Loginza.login` | `/assets/themes/evraz/chunks/tplloginzalogin.chunk.tpl` |
| 18 | `tpl.Loginza.logout` | `/assets/themes/evraz/chunks/tplloginzalogout.chunk.tpl` |
| 19 | `tpl.Loginza.profile` | `/assets/themes/evraz/chunks/tplloginzaprofile.chunk.tpl` |
| 25 | `FredCropperTpl` | `/assets/themes/evraz/chunks/fredcroppertpl.chunk.tpl` |
| 142 | `tpl.Office.remote.login` | `/assets/themes/evraz/chunks/office/tplofficeremotelogin.chunk.tpl` |
| 143 | `tpl.Office.remote.logout` | `/assets/themes/evraz/chunks/office/tplofficeremotelogout.chunk.tpl` |
| 144 | `tpl.Office.ms2.outer` | `/assets/themes/evraz/chunks/office/tplofficems2outer.chunk.tpl` |
| 146 | `tpl.Office.auth.activate` | `/assets/themes/evraz/chunks/office/tplofficeauthactivate.chunk.tpl` |
| 147 | `tpl.Office.profile.activate` | `/assets/themes/evraz/chunks/office/tplofficeprofileactivate.chunk.tpl` |
| 220 | `sendMail_moderator_ticket_toUser` | `/assets/themes/evraz/chunks/sendmail/sendmail_moderator_ticket_touser.chunk.tpl` |
| 222 | `sendMail_moderator_ticket_toModrator` | `/assets/themes/evraz/chunks/sendmail/sendmail_moderator_ticket_tomodrator.chunk.tpl` |

## Категории (`modCategory`)

Основные: `21 Грантовый Конкурс`, `24 Страница` (дочерние `28 Виджеты`, `29 Блоки`), `48 Office`, `51 Tickets`, `52 Concurs Ticket`, `55 Concurs Parent`, `56 Groups grade`, `57 sendMail`, `58 AjaxSnippet`, `59 MigxPageConfigurator`, `60 pThumb`, `65 frontendManager`, `76 StaticElementsLive`, `77 EVRAZ_DT`, `4 MIGX`, `6 pdoTools`, `7 Collections`, `15 TinyMCE Rich Text Editor`, `16 AjaxForm`, `17 FormIt`, `22 LikeDislike`, `27 ClientConfig`, `31 miniShop2`, `35 tplsMs`, `41 turboPages`, `46 modDevTools`, `47 HybridAuth`, `50 ExtraExt`, `61 Resizer`, `64 BackupMODX`, `2 getTables`, `18 Login`, `36 FirstChildRedirect`, `40 php_func`, `44 mspre`, `45 modxMinify`.

## ⚠️ Технические ловушки (проверено)

1. **Basic Auth.** Сайт и шлюз закрыты Basic Auth. Без `-u` корень отдаёт `401` (nginx), `webfetch` без авторизации бесполезен. `send_server.bat` сам подставляет `BASIC_USER`/`BASIC_PASS` из `url.txt`; для HTTP-проверки страниц внутри `tmp/run_task.php` использовался `curl` с этими же кредами.
2. **`send_server.bat` передаёт только поле `p`.** Многие навыки (`siteInfo.php`, `readErrorLog.php`) читают **прямые POST-поля** и игнорируют `p`. Поэтому:
   - `skills/siteInfo.php` без параметров работает (значения по умолчанию);
   - для нестандартных секций/фильтров пиши разовый `tmp/run_task.php`;
   - JSON в `p` через PowerShell-обёртку с кавычками искажается (`\"` попадают в JSON) — передавай простые поля или зашивай параметры в tmp-скрипт.
3. **`modTransportPackage` не загружается xPDO** (`Could not load class: modTransportPackage`). Список пакетов читать SQL-запросом к `modx_transport_packages`.
4. **Fenom-парсер выключен** (`pdotools_fenom_parser=0`). Тема — MODX-синтаксис. Не использовать `|chunk`, `{ignore}`, `{$var}` без проверки/включения парсера.
5. **StaticElementsLive + отсутствующие файлы.** 11 статических чанков ссылаются на несуществующие файлы; при сохранении/синхронизации можно получить ошибку или пустой вывод. Проверять `is_file()`.
6. **Ошибки Fred в `error.log`.** Плагин `Fred` (id 11) активен, но классы отсутствуют. На каждом запросе в лог пишется:
   `Class \Fred\v2\Elements\Event\OnMODXInit not found` (а также `OnLoadWebDocument`, `OnWebPagePrerender`). На момент разведки в `core/cache/logs/error.log` ~12 300 строк; ошибка повторяется. Это не связано с действиями агента, но засоряет лог и может ломать админку Fred. Требует починки/отключения плагина `Fred`.
7. **miniShop2 отключён**, но таблицы и `msCategory` есть (`2790`). Не вызывать процессоры miniShop2 как активные без проверки плагина/событий.
8. **`localizator_content`** — модификатор вывода в `INNER`/`Content`; сниппета `localizator` в списке ключевых нет. Перед правкой контента/шаблонов проверять, зарегистрирован ли модификатор.
9. **`site_url` — https, `server_protocol` — http.** Ссылки и редиректы строить от `site_url`.
10. **Разделы про KIOTO CARS** в `docs/modx-core.md` и `docs/skills-registry.md` (шаблон `auto.main`, TV `cfg_*`, категории 11/12, MIGX-TV `migx_video_reviews` и т.п.) **к этому сайту не относятся** — актуальные факты только в этом файле.

## История/последние действия

- Последние записи «Журнала системы управления» (2026-12-18): `resource_update`, `file_upload`, `directory_create` от пользователя ID 2 (контент-менеджер), загрузка изображений новостей в `assets/images/news/2026/3/...`.
- Корень сайта проверен по HTTP: `200`, `text/html; charset=UTF-8`, `<title>ЕВРАЗ - Социальные инвестиции</title>`.
