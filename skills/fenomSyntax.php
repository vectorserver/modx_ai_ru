<?php
// skills/fenomSyntax.php — СПРАВКА ПО СИНТАКСИ FENOM (pdoTools)
//
// ЗАПУСК: send_server.bat skills/fenomSyntax.php
//
// ВЫВОД: Полная справка по синтаксису Fenom для шаблонов MODX

echo "============================================================\n";
echo "  FENOM SYNTAX REFERENCE — pdoTools для MODX 2.8.9-pl\n";
echo "============================================================\n\n";

echo "=== ТРЕБОВАНИЯ ===\n";
echo "  parser_class           = pdoParser\n";
echo "  pdotools_fenom_default = 1\n";
echo "  pdotools_fenom_parser  = 1\n\n";

echo "=== БАЗОВЫЕ КОНСТРУКЦИИ ===\n";
echo "  Поля ресурса:       {\$_modx->resource.pagetitle}\n";
echo "                      {\$_modx->resource.my_tv}\n";
echo "  Сист. настройки:    {\$_modx->config.site_name}\n";
echo "  Плейсхолдеры:       {\$placeholder} или {\$_pls['placeholder']}\n";
echo "  Ссылки:             {15 | url} или {\$id | url}\n";
echo "  Лексикон:           {'key' | lexicon}\n";
echo "  Чанки:              {'myChunk' | chunk : ['param' => 1]}\n";
echo "                      {include 'myChunk'}\n";
echo "                      {include 'file:chunks/header.tpl'}\n";
echo "  Сниппеты:           {'pdoResources' | snippet : ['parents' => 5]}\n";
echo "                      {'!pdoPage' | snippet : ['parents' => 5]}  (некэшир.)\n";
echo "  Комментарии:        {* комментарий *}\n\n";

echo "=== ПЕРЕМЕННЫЕ И УСЛОВИЯ ===\n";
echo "  Переменные:         {set \$title = \$_modx->resource.longtitle ?: \$_modx->resource.pagetitle}\n";
echo "  Условия:            {if \$cond}...{elseif \$cond2}...{else}...{/if}\n";
echo "  Циклы:              {foreach \$items as \$item}...{/foreach}\n";
echo "  Наследование:       {block 'content'}...{/block}\n";
echo "                      {extends 'template:1'}\n";
echo "                      {extends 'file:templates/base.tpl'}\n\n";

echo "=== КРИТИЧНЫЕ ПРАВИЛА ===\n";
echo "  1. CSS/JS: <style> и <script> ОБЯЗАТЕЛЬНО оборачивать в {ignore}...{/ignore}\n";
echo "     ИЛИ ставить пробел/перенос после {: { \$var}\n";
echo "     Иначе: ошибка компиляции парсера\n\n";
echo "  2. Безопасность: не использовать {php} и прямые вызовы опасных методов\n";
echo "     pdotools_fenom_php и pdotools_fenom_modx по умолчанию отключены\n\n";
echo "  3. Кэш Fenom: при изменении статических файлов напрямую — сбрасывать\n";
echo "     core/cache/default/pdotools/\n\n";

echo "=== МИГРАЦИЯ С [[...]] НА FENOM ===\n";
echo "  [[*pagetitle]]          -> {\$_modx->resource.pagetitle}\n";
echo "  [[++site_name]]         -> {\$_modx->config.site_name}\n";
echo "  [[+placeholder]]        -> {\$placeholder}\n";
echo "  [[~15]]                 -> {15 | url}\n";
echo "  [[%key]]                -> {'key' | lexicon}\n";
echo "  [[\$chunk]]             -> {'chunk' | chunk}\n";
echo "  [[!Snippet]]            -> {'!Snippet' | snippet}\n";
echo "  [[pdoResources]]        -> {'pdoResources' | snippet}\n\n";

echo "=== ПРИМЕРЫ ШАБЛОНОВ ===\n\n";

echo "--- Базовый шаблон ---\n";
echo "{'auto.head' | chunk}\n";
echo "{'auto.header' | chunk}\n";
echo "\n";
echo "<div class=\"page-content\">\n";
echo "    {\$content}\n";
echo "</div>\n";
echo "\n";
echo "{'auto.footer' | chunk}\n\n";

echo "--- Шаблон с условиями ---\n";
echo "{if \$_modx->resource.id == 1}\n";
echo "    <section class=\"hero\">Главная страница</section>\n";
echo "{elseif \$_modx->resource.parent == 5}\n";
echo "    <section class=\"category\">Категория</section>\n";
echo "{else}\n";
echo "    <section class=\"page\">{\$_modx->resource.pagetitle}</section>\n";
echo "{/if}\n\n";

echo "--- Цикл с foreach (MIGX/JSON) ---\n";
echo "{set \$items = \$_modx->resource.my_migx | fromJSON}\n";
echo "{foreach \$items as \$item}\n";
echo "    <div class=\"item\">\n";
echo "        <h3>{\$item.title}</h3>\n";
echo "        <p>{\$item.description}</p>\n";
echo "    </div>\n";
echo "{/foreach}\n\n";

echo "============================================================\n";
echo "  Конец справки\n";
echo "============================================================\n";
