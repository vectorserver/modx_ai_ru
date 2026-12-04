<?php
// Автор: vectorserver
// skills/enable_friendly_urls.php — ЧПУ (Friendly URLs), alias-настройки и .htaccess.
//
// ПАРАМЕТРЫ (POST-поля, все опциональны):
//   friendly_urls             = 1|0, по умолчанию 1
//   friendly_urls_strict      = 1|0, по умолчанию 0
//   friendly_alias_realtime   = 1|0  (генерировать alias в реальном времени)
//   friendly_alias_translit   = none|russian|... (значение для textfield)
//   use_alias_path            = 1|0  (URL с путём родителей: /catalog/engine/tovar.html)
//   use_frozen_parent_uris    = 1|0  (не обновлять URI детей при смене alias родителя)
//   refresh_uris              = 1|0, по умолчанию 1: пересчитать URI (system/refreshuris),
//                               если менялись friendly_urls/use_alias_path/friendly_urls_strict
//   htaccess                  = 1|0, по умолчанию 1: rename(ht.access -> .htaccess), если .htaccess нет
//   dry_run                   = 1 — только план, без изменений
//
// ЧТО ДЕЛАЕТ:
//   1) Настройки ядра (namespace=core) через штатный процессор system/settings/update
//      (сам сбрасывает кэш; при friendly_urls=1 обновляет URI).
//      Уровень 2 (резерв) — modSystemSetting->save() + logManagerAction('setting_update').
//   2) При смене URL-настроек — пересчёт URI штатным процессором system/refreshuris
//      (modResource::refreshURIs), иначе старые uri в modx_site_content остаются без пути.
//   3) Файл .htaccess: если его нет в корне — переименовывает штатный ht.access.
//
// ЗАМЕЧАНИЯ:
//   - Корень сайта — MODX_BASE_PATH (OSPanel: C:/OSPanel/domains/<домен>/).
//   - use_alias_path=1 + friendly_urls_strict=1 меняет адреса всех страниц:
//     старые «плоские» URL перестают работать — это ожидаемо.
//   - ht.access в /manager/ не переименовываем.

if (!function_exists('sk_p')) {
    function sk_p() {
        $P = array();
        if (isset($_POST['p']) && trim((string)$_POST['p']) !== '') {
            $j = json_decode($_POST['p'], true);
            if (!is_array($j)) { throw new Exception('Некорректный JSON в поле p: ' . json_last_error_msg()); }
            $P = $j;
        }
        foreach ($_POST as $k => $v) {
            if ($k === 'code' || $k === 'token' || $k === 'p') { continue; }
            $P[$k] = $v;
        }
        return $P;
    }
}
if (!function_exists('sk_out')) {
    function sk_out($data) {
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
if (!function_exists('sk_run_processor')) {
    function sk_run_processor($action, $data = array(), $options = array()) {
        global $modx;
        $response = $modx->runProcessor($action, $data, $options);
        if (!$response || $response->isError()) {
            $msgs = array();
            if ($response) {
                $message = $response->getMessage();
                if ($message !== '') { $msgs[] = $message; }
                foreach ((array)$response->getFieldErrors() as $fe) {
                    $field = is_object($fe) ? (isset($fe->field) ? $fe->field : '') : (isset($fe['field']) ? $fe['field'] : '');
                    $message = is_object($fe) ? (isset($fe->message) ? $fe->message : '') : (isset($fe['message']) ? $fe['message'] : '');
                    if ($message !== '') { $msgs[] = ($field !== '' ? $field . ': ' : '') . $message; }
                }
            }
            throw new Exception('Процессор "' . $action . '" завершился ошибкой: '
                . (implode('; ', $msgs) ?: 'без сообщения'));
        }
        return $response;
    }
}
if (!function_exists('sk_log_manager')) {
    function sk_log_manager($action, $classKey, $objectId) {
        global $modx;
        $userId = ($modx->user && $modx->user->get('id')) ? (int)$modx->user->get('id') : null;
        $modx->logManagerAction($action, $classKey, $objectId, $userId);
        return $userId;
    }
}

function sk_fu_bool($v, $def = 0) {
    if ($v === null || $v === '') { return $def; }
    $v = strtolower(trim((string)$v));
    return in_array($v, array('1', 'true', 'yes', 'on', 'да'), true) ? 1 : 0;
}

// Установка системной настройки: сначала процессор, при сбое — прямой API.
function sk_fu_set($key, $value, $xtype) {
    global $modx;
    $setting = $modx->getObject('modSystemSetting', array('key' => $key));
    $namespace = $setting ? $setting->get('namespace') : 'core';
    $via = 'processor';
    try {
        sk_run_processor('system/settings/update', array(
            'key' => $key,
            'value' => $value,
            'namespace' => $namespace,
            'xtype' => $xtype,
        ));
    } catch (Throwable $e) {
        $via = 'direct';
        if (!$setting) { $setting = $modx->newObject('modSystemSetting'); $setting->set('key', $key); }
        $setting->set('value', $value);
        if (!$setting->save()) { throw new Exception('Прямое сохранение настройки ' . $key . ' не удалось: ' . $e->getMessage()); }
        sk_log_manager('setting_update', 'modSystemSetting', $key);
    }
    $modx->getCacheManager()->delete('system_settings', array(xPDO::OPT_CACHE_KEY => 'system_settings'));
    $modx->setOption($key, $value);
    $fresh = $modx->getObject('modSystemSetting', array('key' => $key), false);
    return array('key' => $key, 'value' => $fresh ? $fresh->get('value') : null, 'via' => $via);
}

try {
    $P = sk_p();
    $dryRun = !empty($P['dry_run']);

    // Настройки, которые навык умеет менять. bool => combo-boolean, иначе textfield.
    $boolKeys = array(
        'friendly_urls' => array('def' => 1, 'always' => true),
        'friendly_urls_strict' => array('def' => 0, 'always' => true),
        'friendly_alias_realtime' => array('def' => null, 'always' => false),
        'use_alias_path' => array('def' => null, 'always' => false),
        'use_frozen_parent_uris' => array('def' => null, 'always' => false),
    );
    $textKeys = array(
        'friendly_alias_translit' => array('def' => null, 'always' => false),
        'friendly_alias_translit_class' => array('def' => null, 'always' => false),
    );

    $targets = array();
    foreach ($boolKeys as $key => $cfg) {
        if (!$cfg['always'] && (!isset($P[$key]) || trim((string)$P[$key]) === '')) { continue; }
        $targets[$key] = array(
            'value' => sk_fu_bool(isset($P[$key]) ? $P[$key] : $cfg['def'], (int)$cfg['def']),
            'xtype' => 'combo-boolean',
        );
    }
    foreach ($textKeys as $key => $cfg) {
        if (!$cfg['always'] && (!isset($P[$key]) || trim((string)$P[$key]) === '')) { continue; }
        $targets[$key] = array(
            'value' => trim((string)(isset($P[$key]) ? $P[$key] : $cfg['def'])),
            'xtype' => 'textfield',
        );
    }

    $doHtaccess = !isset($P['htaccess']) || sk_fu_bool($P['htaccess'], 1);
    $refreshUris = !isset($P['refresh_uris']) || sk_fu_bool($P['refresh_uris'], 1);
    $base = rtrim(MODX_BASE_PATH, '/\\') . DIRECTORY_SEPARATOR;
    $htPath = $base . '.htaccess';
    $htSrc = $base . 'ht.access';

    $before = array();
    foreach ($targets as $key => $t) {
        $s = $modx->getObject('modSystemSetting', array('key' => $key));
        $before[$key] = $s ? (string)$s->get('value') : null;
    }

    $out = array(
        'ok' => true,
        'dry_run' => $dryRun,
        'base_path' => $base,
        'settings_before' => $before,
        'settings_target' => array_map(function ($t) { return $t['value']; }, $targets),
        'htaccess_exists' => file_exists($htPath),
        'ht_access_exists' => file_exists($htSrc),
        'changes' => array(),
        'warnings' => array(),
    );

    // --- .htaccess ---
    $needHtaccess = $doHtaccess && !file_exists($htPath);
    if ($needHtaccess && !file_exists($htSrc)) {
        $out['warnings'][] = 'Нет ни .htaccess, ни ht.access в ' . $base . ' — файл нужно создать вручную';
    }
    $out['plan'] = array(
        'settings' => array(),
        'htaccess' => $needHtaccess ? (file_exists($htSrc) ? 'rename ht.access -> .htaccess' : 'невозможно: ht.access отсутствует') : 'не требуется',
        'refresh_uris' => $refreshUris ? 'system/refreshuris' : 'пропущено',
    );
    foreach ($targets as $key => $t) {
        $out['plan']['settings'][] = $key . ': ' . var_export($before[$key], true) . ' -> ' . $t['value'];
    }

    if ($dryRun) { sk_out($out); exit; }

    // --- Применение настроек ---
    $urlSettingsChanged = false;
    foreach ($targets as $key => $t) {
        if ($before[$key] === (string)$t['value']) {
            $out['changes'][] = array('key' => $key, 'value' => $t['value'], 'via' => 'skip', 'note' => 'уже установлено');
            continue;
        }
        $urlSettingsChanged = true;
        $res = sk_fu_set($key, $t['value'], $t['xtype']);
        $out['changes'][] = $res;
        if ((string)$res['value'] !== (string)$t['value']) {
            $out['warnings'][] = 'Настройка ' . $key . ' не применилась: ожидалось ' . $t['value'] . ', получено ' . var_export($res['value'], true);
        }
    }

    // --- .htaccess: переименование штатного ht.access ---
    $createdHtaccess = false;
    if ($needHtaccess && file_exists($htSrc)) {
        $renamed = @rename($htSrc, $htPath);
        if (!$renamed) {
            $content = @file_get_contents($htSrc);
            if ($content === false || @file_put_contents($htPath, $content) === false) {
                $out['warnings'][] = 'Не удалось переименовать ht.access в .htaccess (права доступа)';
            }
        }
        clearstatcache(true, $htPath);
        $createdHtaccess = file_exists($htPath);
    }
    if (file_exists($htPath)) {
        $ht = (string)@file_get_contents($htPath);
        $baseDir = null;
        if (preg_match_all('/^RewriteBase\s+(\S+)/mi', $ht, $mm) && !empty($mm[1])) {
            $baseDir = end($mm[1]);
        }
        $out['htaccess'] = array(
            'path' => $htPath,
            'created' => $createdHtaccess,
            'size' => filesize($htPath),
            'rewrite_engine' => (bool)preg_match('/^RewriteEngine\s+On/mi', $ht),
            'rewrite_base' => $baseDir,
            'friendly_rule' => (bool)preg_match('/RewriteRule\s+\^\(\.\*\)\$\s+index\.php\?q=\$1/i', $ht),
            'ht_access_left' => file_exists($htSrc),
        );
    } elseif ($needHtaccess) {
        $out['htaccess'] = array('created' => false, 'note' => 'файл не создан');
    } else {
        $out['htaccess'] = array('created' => false, 'note' => 'пропущено (htaccess=0)');
    }

    // --- Пересчёт URI (обязателен после смены URL-настроек) ---
    $out['uris'] = array('refreshed' => false);
    if ($refreshUris && $urlSettingsChanged) {
        try {
            sk_run_processor('system/refreshuris', array());
            $stmt = $modx->query("SELECT COUNT(*) c FROM " . $modx->getTableName('modResource') . " WHERE uri IS NOT NULL AND uri <> ''");
            $row = $stmt ? $stmt->fetch(PDO::FETCH_ASSOC) : array('c' => null);
            $out['uris'] = array('refreshed' => true, 'via' => 'processor', 'resources_with_uri' => $row ? (int)$row['c'] : null);
        } catch (Throwable $e) {
            $out['uris'] = array('refreshed' => false, 'via' => 'direct', 'error' => $e->getMessage());
            $modx->call('modResource', 'refreshURIs', array(&$modx));
            $out['uris']['fallback'] = 'modResource::refreshURIs() выполнен напрямую';
        }
    }

    // --- Сброс кэша и проверка актуальных настроек ---
    $modx->cacheManager->refresh(array('auto_assign' => array()));
    $out['settings_after'] = array();
    foreach ($targets as $key => $t) {
        $s = $modx->getObject('modSystemSetting', array('key' => $key), false);
        $out['settings_after'][$key] = $s ? (string)$s->get('value') : null;
    }
    $out['sample_urls'] = array(
        'home' => $modx->makeUrl(1, 'web', '', 'full'),
        'catalog' => $modx->makeUrl(2, 'web', '', 'full'),
        'product_6' => $modx->makeUrl(6, 'web', '', 'full'),
    );
    $out['ok'] = empty($out['warnings'])
        && ((string)$out['settings_after']['friendly_urls'] === (string)$targets['friendly_urls']['value'])
        && (!empty($out['htaccess']['created']) || !empty($out['htaccess']['note'])
            || !empty($out['htaccess']['rewrite_engine']));
    sk_out($out);
} catch (Throwable $e) {
    sk_out(array('ok' => false, 'error' => $e->getMessage()));
}
