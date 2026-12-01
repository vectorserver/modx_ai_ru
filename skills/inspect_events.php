<?php
// Автор: vectorserver
// skills/inspect_events.php — РАЗВЕДКА КОМПОНЕНТОВ И СОБЫТИЙ (read-only, ничего не меняет)
// Самодостаточен: запускается одним curl'ом, ничего не подгружает с диска.
//
// Что показывает:
//  1. components  — установленные транспортные пакеты (modTransportPackage) + namespace'ы (modNamespace).
//  2. events      — все зарегистрированные системные события (modEvent) с привязанными
//                   плагинами (modPluginEvent -> modPlugin), включая priority и disabled.
//  3. summary     — сводка: всего событий, события сторонних компонентов
//                   (groupname не из списка ядра MODX), активные/отключённые плагины, разбивка по группам.
//  4. third_party — только события сторонних компонентов (Babel, miniShop2, Tickets, Fred и т.д.).
//
// Особенности MODX 2.8.9, учтённые в скрипте:
//   - modEvent (modx_system_eventnames) НЕ имеет поля id, PK = name;
//   - modPlugin НЕ имеет поля namespace, namespace берётся из категории;
//   - modTransportPackage не грузится без сервиса -> читаем таблицу transport_packages напрямую;
//   - `release` — зарезервированное слово MySQL 8, поэтому в SQL берётся в backticks.
//
// ПАРАМЕТРЫ (обычные POST-поля, без кавычек внутри значений):
//   group       = фильтр по groupname события (например miniShop2). Пусто = все группы.
//   q           = подстрока-фильтр по имени события / плагина / пакета (регистронезависимо).
//   plugin      = фильтр: только события, на которые подписан плагин с этим именем.
//   active_only = 1 (default) — считать только активные (disabled=0) плагины; 0 — все.
//   limit       = максимум строк в секциях events/third_party (default 200).
//
// ЗАПУСК (PowerShell):
//   curl.exe -s -X POST "<API_URL>" -H "X-Api-Token: <TOKEN>" -H "X-Api-User: <API_USER>" `
//     --data-urlencode "code@skills/inspect_events.php" `
//     -d "group=miniShop2" -d "active_only=1" -d "limit=100"

$P = array();
foreach ($_POST as $k => $v) { if ($k !== 'code' && $k !== 'token') { $P[$k] = $v; } }

$group       = isset($P['group']) ? trim((string)$P['group']) : '';
$q           = isset($P['q']) ? trim((string)$P['q']) : '';
$pluginF     = isset($P['plugin']) ? trim((string)$P['plugin']) : '';
$activeOnly  = !isset($P['active_only']) || (string)$P['active_only'] !== '0';
$limit       = isset($P['limit']) ? max(1, (int)$P['limit']) : 200;

// getTableName() УЖЕ возвращает имя в backticks — повторно оборачивать НЕЛЬЗЯ.
function ie_t($class) { global $modx; $t = $modx->getTableName($class); return $t ? $t : '`?`'; }
function ie_rows($sql, $args = array()) {
    global $modx;
    try {
        // xPDO 2.x $modx->query() НЕ связывает ?-параметры (принимает один аргумент).
        if (!empty($args)) {
            foreach ($args as $a) {
                $qv = (is_int($a) || is_float($a)) ? (string)$a : $modx->quote((string)$a);
                $p = strpos($sql, '?');
                if ($p === false) { break; }
                $sql = substr_replace($sql, $qv, $p, 1);
            }
        }
        $st = $modx->query($sql);
        return $st ? $st->fetchAll(PDO::FETCH_ASSOC) : array();
    } catch (Throwable $e) {
        return array(array('SQL_ERROR' => $e->getMessage()));
    }
}
function ie_pass($haystack) { global $q; return $q === '' || stripos((string)$haystack, $q) !== false; }

// ---------- 1. Установленные компоненты ----------
$components = array();

// 1a. Транспортные пакеты (установленные).
// ВНИМАНИЕ: класс modTransportPackage в 2.8.9 не грузится без отдельного сервиса,
// поэтому читаем таблицу напрямую по префиксу.
$pkgTable = '`' . $modx->getOption('table_prefix') . 'transport_packages`';
foreach (ie_rows(
    'SELECT package_name, version_major, version_minor, version_patch, `release`, '
    . 'installed, `state` FROM ' . $pkgTable . ' ORDER BY package_name'
) as $r) {
    if (isset($r['SQL_ERROR'])) { $components['packages'] = $r; break; }
    if (empty($r['installed'])) { continue; }
    if (!ie_pass($r['package_name'])) { continue; }
    $components['packages'][] = array(
        'package' => $r['package_name'],
        'version' => $r['version_major'] . '.' . $r['version_minor'] . '.' . $r['version_patch'] . '-' . $r['release'],
        'installed' => $r['installed'],
    );
}
if (!isset($components['packages'])) { $components['packages'] = array(); }

// 1b. Namespace'ы (у каждого компонента/дополнения свой)
foreach (ie_rows('SELECT name, path FROM ' . ie_t('modNamespace') . ' ORDER BY name') as $r) {
    if (isset($r['SQL_ERROR'])) { $components['namespaces'] = $r; break; }
    if (!ie_pass($r['name'])) { continue; }
    $components['namespaces'][] = array('name' => $r['name'], 'path' => $r['path']);
}
if (!isset($components['namespaces'])) { $components['namespaces'] = array(); }

// ---------- 2. События + активные плагины ----------
// ВНИМАНИЕ: таблица событий (modx_system_eventnames) НЕ имеет поля id — PK это name.
$evSql = 'SELECT name, service, groupname FROM ' . ie_t('modEvent');
$evArgs = array();
if ($group !== '') { $evSql .= ' WHERE groupname = ?'; $evArgs[] = $group; }
$evSql .= ' ORDER BY groupname, name';

$plSql = 'SELECT pe.event, pe.priority, pe.pluginid, p.name, p.category, p.disabled '
    . 'FROM ' . ie_t('modPluginEvent') . ' pe '
    . 'LEFT JOIN ' . ie_t('modPlugin') . ' p ON p.id = pe.pluginid '
    . 'ORDER BY pe.event, pe.priority, p.name';

// В MODX 2.8.9 у modPlugin и modCategory НЕТ поля namespace —
// сопоставить плагин с namespace по БД нельзя, поэтому здесь namespace = null.
$catNs = array();

$subs = array(); // event => [plugins]
foreach (ie_rows($plSql) as $r) {
    if (isset($r['SQL_ERROR'])) { $subs = $r; break; }
    $cid = (int)$r['category'];
    $subs[$r['event']][] = array(
        'id'        => (int)$r['pluginid'],
        'name'      => $r['name'],
        'namespace' => isset($catNs[$cid]) ? $catNs[$cid] : null,
        'priority'  => (int)$r['priority'],
        'disabled'  => (int)$r['disabled'],
    );
}

// Группы событий, которые регистрирует сам ядро MODX (всё остальное — сторонние компоненты).
$coreGroups = array(
    '', 'Resources', 'Templates', 'Template Variables', 'Chunks', 'Snippets', 'Plugins',
    'Plugin Events', 'Categories', 'Users', 'User Groups', 'User Profiles', 'Security',
    'System', 'Settings', 'Contexts', 'Media Sources', 'Package Manager', 'RichText Editor',
    'Property Sets', 'Internationalization',
);


$events = array();
$thirdParty = array();
$byGroup = array();
$customEvents = 0;
$evTotal = 0;
$totalActive = 0;
$totalDisabled = 0;
$pluginSet = array(); // id => name (уникальные плагины)

foreach (ie_rows($evSql, $evArgs) as $e) {
    if (isset($e['SQL_ERROR'])) { $events[] = $e; break; }
    if (!ie_pass($e['name'])) { continue; }

    $plugins = isset($subs[$e['name']]) ? $subs[$e['name']] : array();
    // фильтр "только события плагина X"
    if ($pluginF !== '') {
        $match = false;
        foreach ($plugins as $pl) { if (stripos((string)$pl['name'], $pluginF) !== false) { $match = true; break; } }
        if (!$match) { continue; }
    }
    if ($activeOnly) {
        $plugins = array_values(array_filter($plugins, function ($pl) { return empty($pl['disabled']); }));
        // если запрошен active_only и на событии нет активных плагинов — оставляем событие,
        // но помечаем, чтобы было видно, что подписок нет.
    }

    $hasActive = false;
    foreach ($plugins as $pl) {
        if (empty($pl['disabled'])) { $hasActive = true; $totalActive++; }
        else { $totalDisabled++; }
        if ($pl['name'] !== null) { $pluginSet[$pl['id']] = $pl['name']; }
    }

    $grp = $e['groupname'] !== null ? (string)$e['groupname'] : '';
    $isCustom = !in_array($grp, $coreGroups, true);
    if ($isCustom) { $customEvents++; }
    $key = $grp === '' ? '(без группы / core)' : $grp;
    $byGroup[$key] = (isset($byGroup[$key]) ? $byGroup[$key] : 0) + 1;
    $evTotal++;

    $row = array(
        'name'      => $e['name'],
        'service'   => (int)$e['service'],
        'groupname' => $grp,
        'custom'    => $isCustom ? 1 : 0,
        'plugins'   => $plugins,
    );
    $events[] = $row;
    if ($isCustom) { $thirdParty[] = $row; }
}

$events = array_slice($events, 0, $limit);
if (!isset($thirdParty)) { $thirdParty = array(); }
$thirdParty = array_slice($thirdParty, 0, $limit);

// ---------- 3. Сводка ----------
arsort($byGroup);
$summary = array(
    'total_events'        => $evTotal,
    'custom_events'       => $customEvents,
    'unique_plugins'      => count($pluginSet),
    'active_subscriptions'=> $totalActive,
    'disabled_subscriptions' => $totalDisabled,
    'by_group'            => $byGroup,
);

$out = array(
    'meta' => array(
        'version'   => $modx->getOption('settings_version'),
        'php'       => PHP_VERSION,
        'site_url'  => $modx->getOption('site_url'),
        'filters'   => array('group' => $group, 'q' => $q, 'plugin' => $pluginF, 'active_only' => $activeOnly ? 1 : 0, 'limit' => $limit),
        'time'      => date('c'),
    ),
    'summary'      => $summary,
    'components'   => $components,
    'events'       => $events,
    'third_party'  => $thirdParty,
);

echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
