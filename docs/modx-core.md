# Процессоры MODX, события и Fenom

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

## Правила Fenom (`pdoTools`)
- Вёрстку делать на Fenom (`{$_modx->resource.pagetitle}`, `{$_modx->config.site_name}`, `{15 | url}`, `{'Chunk' | chunk}`, `{'!pdoPage' | snippet}`).
- **Чанки подключай через фильтр:** `{'auto.head' | chunk}` — **НЕЛЬЗЯ** `{include "chunk:auto.head"}` (ломает pdoTools парсер с ошибкой `Provider for 'chunk' not found`).
- В `msProducts` на странице товара передавать `'parents' => $_modx->resource.parent` и `'resources' => $_modx->resource.id`.
- Не использовать `{php}` и опасные методы `$_modx`.
- При изменении статических файлов на диске очищать `core/cache/default/pdotools/`.

## Ловушки ядра MODX 2.8.9
- `friendly_alias_translit = russian` требует `core/components/translit/modtransliterate.class.php` (+ копия в `model/translit/`).
- После `use_alias_path=1` в `auto.header` добавлен `<base href="{$_modx->config.site_url}">`; при смене настроек URI вызывать `system/refreshuris`.
- `modEvent` не имеет `id` (PK = `name`). У `modPlugin`, `modSnippet`, `modCategory` нет поля `namespace`.
- `accessAction` не существует — читать через `modAction` + `modx_access_action`.
- `$modx->query($sql)` не биндит `?` — экранировать через `$modx->quote()`.
- `modRestResponse` не имеет `toArray()` — использовать `toXml()` и поле `response`.
