<?php
// Автор: vectorserver
// skills/clientConfig.php — НАСТРОЙКИ ClientConfig (класс cgSetting)
//
// ВАЖНО: настройки ClientConfig лежат НЕ в modSystemSetting, а в отдельной таблице
// modx_clientconfig_setting (класс cgSetting). Плагин ClientConfig (события OnHandleRequest,
// OnMODXInit, pdoToolsOnFenomInit) публикует их в $modx->config, поэтому в шаблонах доступны
// как [[++<key>]] и {$_modx->config.<key>} (в web-контексте тоже).
//
// ПРАВИЛО ПРОЕКТА:
//   1) Основной путь — штатный процессор clientconfig/mgr/settings/{create,update,remove}
//      (передаётся processors_path = core/components/clientconfig/processors/).
//   2) Резерв — прямой xPDO save() + сброс кэша 'clientconfig' (system_settings) + журнал.
//
// ПАРАМЕТРЫ (POST поле "p", JSON):
//   action  : "list" | "get" | "update" | "create" | "remove" (default "list")
//   key     : ключ настройки (обязателен для get/update/create/remove)
//   value   : значение (для create/update)
//   label   : подпись (для create)
//   xtype   : тип поля (default "textfield")
//   group   : id группы (default 1)
//   x       : для list — фильтр по key/label
//   dry_run : 1 — без сохранения
//
// ЗАПУСК:
//   send_server.bat skills/clientConfig.php "{\"action\":\"list\"}"
//   send_server.bat skills/clientConfig.php "{\"action\":\"get\",\"key\":\"email_admins\"}"
//   send_server.bat skills/clientConfig.php "{\"action\":\"update\",\"key\":\"email_admins\",\"value\":\"a@x.ru,b@y.ru\"}"

$P = array();
if (isset($_POST['p'])) {
    $P = json_decode($_POST['p'], true);
    if (!is_array($P)) { throw new Exception('Некорректный JSON в параметре p: ' . json_last_error_msg()); }
}
$action = isset($P['action']) ? (string)$P['action'] : 'list';
$dry = !empty($P['dry_run']);

// Модель ClientConfig
$modx->addPackage('clientconfig', MODX_CORE_PATH . 'components/clientconfig/model/');
$PROC = MODX_CORE_PATH . 'components/clientconfig/processors/';

function cc_log_manager($act, $id) {
    global $modx;
    $uid = ($modx->user && $modx->user->get('id')) ? (int)$modx->user->get('id') : null;
    $modx->logManagerAction($act, 'cgSetting', (int)$id, $uid);
}
function cc_clear_cache() {
    global $modx;
    $modx->getCacheManager()->delete('clientconfig', array(xPDO::OPT_CACHE_KEY => 'system_settings'));
    $modx->cacheManager->refresh();
}

// ---- LIST ----
if ($action === 'list') {
    $x = isset($P['x']) ? (string)$P['x'] : '';
    $items = array();
    foreach ($modx->getCollection('cgSetting') as $s) {
        $row = array(
            'id' => (int)$s->get('id'),
            'key' => (string)$s->get('key'),
            'label' => (string)$s->get('label'),
            'value' => (string)$s->get('value'),
            'xtype' => (string)$s->get('xtype'),
            'group' => (int)$s->get('group'),
        );
        if ($x !== '' && stripos($row['key'] . ' ' . $row['label'], $x) === false) { continue; }
        $items[] = $row;
    }
    echo json_encode(array('ok' => true, 'action' => 'list', 'count' => count($items), 'items' => $items), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return;
}

// ---- GET ----
if ($action === 'get') {
    $key = isset($P['key']) ? (string)$P['key'] : '';
    if ($key === '') { throw new Exception('Для action=get нужен параметр key'); }
    $s = $modx->getObject('cgSetting', array('key' => $key));
    if (!$s) {
        echo json_encode(array('ok' => false, 'error' => 'Настройка не найдена: ' . $key), JSON_UNESCAPED_UNICODE);
        return;
    }
    echo json_encode(array('ok' => true, 'action' => 'get', 'item' => $s->toArray(), 'config_value' => $modx->getOption($key, null, null)), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return;
}

// ---- REMOVE ----
if ($action === 'remove') {
    $key = isset($P['key']) ? (string)$P['key'] : '';
    if ($key === '') { throw new Exception('Для action=remove нужен параметр key'); }
    $s = $modx->getObject('cgSetting', array('key' => $key));
    if (!$s) { throw new Exception('Настройка не найдена: ' . $key); }
    if ($dry) {
        echo json_encode(array('dry_run' => true, 'action' => 'remove', 'key' => $key, 'id' => (int)$s->get('id')), JSON_UNESCAPED_UNICODE);
        return;
    }
    $id = (int)$s->get('id');
    try {
        $modx->runProcessor('mgr/settings/remove', array('id' => $id), array('processors_path' => $PROC));
    } catch (Throwable $e) {
        $s->remove();
        cc_log_manager('cgsetting_remove', $id);
    }
    cc_clear_cache();
    echo json_encode(array('ok' => true, 'action' => 'removed', 'key' => $key, 'id' => $id), JSON_UNESCAPED_UNICODE);
    return;
}

// ---- CREATE / UPDATE ----
$key = isset($P['key']) ? (string)$P['key'] : '';
if ($key === '') { throw new Exception('Обязателен параметр key для action: ' . $action); }
$value = isset($P['value']) ? (string)$P['value'] : '';
$label = isset($P['label']) ? (string)$P['label'] : '';
$xtype = isset($P['xtype']) ? (string)$P['xtype'] : 'textfield';
$group = isset($P['group']) ? (int)$P['group'] : 1;

$s = $modx->getObject('cgSetting', array('key' => $key));
$isNew = !$s;
$verb = $isNew ? 'create' : 'update';

if ($dry) {
    echo json_encode(array('dry_run' => true, 'action' => $verb, 'key' => $key, 'value' => $value, 'isNew' => $isNew), JSON_UNESCAPED_UNICODE);
    return;
}

$data = array('key' => $key, 'value' => $value, 'xtype' => $xtype);
if ($label !== '') { $data['label'] = $label; }
if ($isNew) { $data['group'] = $group; }
else { $data['id'] = (int)$s->get('id'); }

try {
    $modx->runProcessor('mgr/settings/' . $verb, $data, array('processors_path' => $PROC));
    $via = 'processor';
} catch (Throwable $e) {
    if ($isNew) {
        $s = $modx->newObject('cgSetting');
        $s->set('key', $key);
        $s->set('label', $label);
        $s->set('xtype', $xtype);
        $s->set('group', $group);
    }
    $s->set('value', $value);
    $s->save();
    cc_log_manager($verb === 'create' ? 'cgsetting_create' : 'cgsetting_update', (int)$s->get('id'));
    $via = 'direct';
}
cc_clear_cache();

$fresh = $modx->getObject('cgSetting', array('key' => $key), false);
echo json_encode(array(
    'ok' => true, 'via' => $via, 'action' => ($isNew ? 'created' : 'updated'),
    'key' => $key, 'value' => $fresh ? (string)$fresh->get('value') : null,
    'config_value' => $modx->getOption($key, null, null),
), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
