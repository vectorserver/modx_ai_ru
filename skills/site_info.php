<?php
// Автор: vectorserver
// skills/site_info.php — РАЗВЕДКА СОСТОЯНИЯ САЙТА (read-only, ничего не меняет)
// Самодостаточен: запускается одним curl'ом, ничего не подгружает с диска.
//
// ПАРАМЕТРЫ (обычные POST-поля, без кавычек внутри значений):
//   sections = templates,chunks,tvs,resources,snippets,plugins,categories,namespaces,mail,settings
//              default: "templates,chunks,tvs,resources,snippets,plugins,mail"
//   q        = подстрока-фильтр по имени/заголовку (регистронезависимо)
//   limit    = максимум строк в секции (default 60)
//   sk       = фильтр системных настроек (когда sections содержит settings)
//
// ЗАПУСК (PowerShell):
//   curl.exe -s -X POST "<API_URL>" -H "X-Api-Token: <TOKEN>" -H "X-Api-User: <API_USER>" `
//     --data-urlencode "code@skills/site_info.php" `
//     -d "sections=templates,chunks,mail" -d "q=order" -d "limit=30"

$P = array();
foreach ($_POST as $k => $v) { if ($k !== 'code' && $k !== 'token' && $k !== 'p') { $P[$k] = $v; } }
if (isset($P['p'])) { unset($P['p']); }

$sections = array();
foreach (explode(',', isset($P['sections']) && $P['sections'] !== '' ? $P['sections'] : 'templates,chunks,tvs,resources,snippets,plugins,mail') as $x) {
    $x = trim($x);
    if ($x !== '') { $sections[] = $x; }
}
$q = isset($P['q']) ? trim((string)$P['q']) : '';
$limit = isset($P['limit']) ? max(1, (int)$P['limit']) : 60;

// ВАЖНО: xPDO getTableName() УЖЕ возвращает имя в backticks (`modx_site_templates`),
// поэтому additional backticks добавлять НЕЛЬЗЯ — получится невалидный SQL и FALSE.
function si_t($class) { global $modx; $t = $modx->getTableName($class); return $t ? $t : '`?`'; }
function si_rows($sql, $args = array()) {
    global $modx;
    try {
        // ВНИМАНИЕ: xPDO 2.x $modx->query() принимает только один аргумент и НЕ
        // связывает ?-параметры. Подставляем значения через $modx->quote().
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
        return array('SQL_ERROR' => $e->getMessage());
    }
}
function si_pass($name) { global $q; return $q === '' || stripos((string)$name, $q) !== false; }

$out = array('meta' => array(
    'settings_version' => $modx->getOption('settings_version'),
    'php' => PHP_VERSION,
    'ctx' => $modx->context->get('key'),
    'user' => $modx->user ? $modx->user->get('username') : null,
    'parser' => $modx->getOption('parser_class'),
    'site_url' => $modx->getOption('site_url'),
    'db' => $modx->getOption('dbtype') . ':' . $modx->getOption('dbname'),
    'core_path' => $modx->getOption('core_path'),
    'base_path' => $modx->getOption('base_path'),
    'time' => date('c'),
));

foreach ($sections as $s) {
    switch ($s) {
        case 'templates':
            $rows = array();
            foreach (si_rows('SELECT id, templatename, description, category, static, static_file FROM ' . si_t('modTemplate') . ' ORDER BY id') as $r) {
                if (si_pass($r['templatename'])) { $rows[] = $r; }
            }
            $out['templates'] = array('found' => count($rows), 'items' => array_slice($rows, 0, $limit));
            break;

        case 'chunks':
            $rows = array();
            foreach (si_rows('SELECT id, name, category, static, static_file FROM ' . si_t('modChunk') . ' ORDER BY name') as $r) {
                if (si_pass($r['name'])) { $rows[] = $r; }
            }
            $out['chunks'] = array('found' => count($rows), 'items' => array_slice($rows, 0, $limit));
            break;

        case 'tvs':
            $map = array();
            foreach (si_rows('SELECT tmplvarid, templateid FROM ' . si_t('modTemplateVarTemplate')) as $l) {
                $map[$l['tmplvarid']][] = (int)$l['templateid'];
            }
            $rows = array();
            foreach (si_rows('SELECT id, name, caption, type, category, locked FROM ' . si_t('modTemplateVar') . ' ORDER BY name') as $r) {
                if (!si_pass($r['name'] . ' ' . $r['caption'])) { continue; }
                $r['templates'] = isset($map[$r['id']]) ? $map[$r['id']] : array();
                $rows[] = $r;
            }
            $out['tvs'] = array('found' => count($rows), 'items' => array_slice($rows, 0, $limit));
            break;

        case 'resources':
            $rows = array();
            foreach (si_rows('SELECT id, pagetitle, alias, template, parent, published, deleted, menuindex, class_key FROM ' . si_t('modResource') . ' ORDER BY id LIMIT ' . ($limit * 6)) as $r) {
                if (si_pass($r['pagetitle'] . ' ' . $r['alias'])) { $rows[] = $r; }
            }
            $out['resources'] = array('found' => count($rows), 'items' => array_slice($rows, 0, $limit));
            break;

        case 'snippets':
            $rows = array();
            foreach (si_rows('SELECT id, name, category FROM ' . si_t('modSnippet') . ' ORDER BY name') as $r) {
                if (si_pass($r['name'])) { $rows[] = $r; }
            }
            $out['snippets'] = array('found' => count($rows), 'items' => array_slice($rows, 0, $limit));
            break;

        case 'plugins':
            $rows = array();
            foreach (si_rows('SELECT id, name, category, disabled FROM ' . si_t('modPlugin') . ' ORDER BY name') as $r) {
                if (si_pass($r['name'])) { $rows[] = $r; }
            }
            $out['plugins'] = array('found' => count($rows), 'items' => array_slice($rows, 0, $limit));
            break;

        case 'categories':
            $rows = array();
            foreach (si_rows('SELECT id, category, namespace FROM ' . si_t('modCategory') . ' ORDER BY id') as $r) {
                if (si_pass($r['category'])) { $rows[] = $r; }
            }
            $out['categories'] = array('items' => array_slice($rows, 0, $limit));
            break;

        case 'namespaces':
            $rows = array();
            foreach (si_rows('SELECT name, path FROM ' . si_t('modNamespace') . ' ORDER BY name') as $r) {
                if (si_pass($r['name'])) { $rows[] = $r; }
            }
            $out['namespaces'] = array('items' => array_slice($rows, 0, $limit));
            break;

        case 'mail':
            $mail = array();
            foreach (array('emailsender','emailfrom','mail_method','smtp_host','smtp_port','smtp_user',
                           'smtp_secure','smtp_auth','phpmail_from','mail_charset','mail_encoding') as $k) {
                $mail[$k] = $modx->getOption($k);
            }
            $out['mail'] = $mail;
            break;

        case 'settings':
            $sk = isset($P['sk']) ? (string)$P['sk'] : '';
            $sql = 'SELECT `key`, value, xtype, namespace FROM ' . si_t('modSystemSetting');
            $args = array();
            if ($sk !== '') { $sql .= ' WHERE `key` LIKE ? OR namespace LIKE ?'; $args = array('%' . $sk . '%', '%' . $sk . '%'); }
            $sql .= ' ORDER BY namespace, `key` LIMIT ' . ($limit * 4);
            $rows = array();
            foreach (si_rows($sql, $args) as $r) { if (si_pass($r['key'])) { $rows[] = $r; } }
            $out['settings'] = array('items' => array_slice($rows, 0, $limit));
            break;

        default:
            $out['unknown_sections'][] = $s;
    }
}

echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
