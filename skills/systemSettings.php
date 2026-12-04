<?php
// Автор: vectorserver
// skills/systemSettings.php — CRUD СИСТЕМНЫХ НАСТРОЕК (modSystemSetting)
//
// ПРАВИЛО ПРОЕКТА:
//   1) Основной путь — штатные процессоры system/setting/create | update | remove.
//      Процессор сам валидирует, вызывает события и пишет журнал.
//   2) Резервный путь (force_direct=1) — прямой xPDO API
//      + invokeEvent + logManagerAction.
//
// ПАРАМЕТРЫ (POST поле "p", JSON):
//   action     : "list" | "get" | "create" | "update" | "remove" (default "list")
//   key        : ключ настройки (обязательно для get/create/update/remove)
//   value      : значение (для create/update)
//   name       : лексическое имя (для create)
//   namespace  : пространство имён (для create)
//   area       : область настройки (для create)
//   xtype      : xtype для рендеринга (необяз.)
//   islexed    : 1/0 (default 0)
//   x           : для list — фильтр по ключу/имени/пространству/области
//   limit, start : пагинация для list (default 50/0)
//   sort, dir  : сортировка для list (default key/ASC)
//   dry_run    : 1 — без сохранения
//   force_direct: 1 — принудительно прямой API
//
// ЗАПУСК:
//   curl.exe -s -X POST "<API_URL>" -H "X-Api-Token: <TOKEN>" -H "X-Api-User: <API_USER>" `
//     --data-urlencode 'p={"action":"list","x":"friendly_url"}'
//   curl.exe -s -X POST "<API_URL>" -H "X-Api-Token: <TOKEN>" -H "X-Api-User: <API_USER>" `
//     --data-urlencode 'p={"action":"update","key":"friendly_urls","value":"1"}'

$P = array();
if (isset($_POST['p'])) {
    $P = json_decode($_POST['p'], true);
    if (!is_array($P)) { throw new Exception('Некорректный JSON в параметре p: ' . json_last_error_msg()); }
}
$action = isset($P['action']) ? (string)$P['action'] : 'list';
$dry = !empty($P['dry_run']);
$forceDirect = !empty($P['force_direct']);

// ---- Утилиты ----
function ss_processor_exists($action) {
    $base = MODX_CORE_PATH . 'model/modx/processors/';
    $action = ltrim($action, '/');
    return is_file($base . $action . '.class.php') || is_file($base . $action . '.php');
}
function ss_run_processor($action, $data) {
    global $modx;
    $resp = $modx->runProcessor($action, $data);
    if (!$resp || $resp->isError()) {
        $msgs = array();
        if ($resp) {
            if ($resp->getMessage() !== '') { $msgs[] = $resp->getMessage(); }
            foreach ((array)$resp->getFieldErrors() as $fe) {
                $field = is_object($fe) ? (isset($fe->field) ? $fe->field : '') : (isset($fe['field']) ? $fe['field'] : '');
                $message = is_object($fe) ? (isset($fe->message) ? $fe->message : '') : (isset($fe['message']) ? $fe['message'] : '');
                if (!empty($message)) { $msgs[] = (!empty($field) ? $field . ': ' : '') . $message; }
            }
        }
        throw new Exception('Процессор "' . $action . '" завершился ошибкой: ' . (implode('; ', $msgs) ?: 'без сообщения'));
    }
    return $resp;
}
function ss_log_manager($act, $classKey, $id) {
    global $modx;
    $uid = ($modx->user && $modx->user->get('id')) ? (int)$modx->user->get('id') : null;
    $modx->logManagerAction($act, $classKey, (int)$id, $uid);
}

// ---- LIST ----
if ($action === 'list') {
    $x = isset($P['x']) ? (string)$P['x'] : '';
    $limit = isset($P['limit']) ? (int)$P['limit'] : 50;
    $start = isset($P['start']) ? (int)$P['start'] : 0;
    $sort = isset($P['sort']) ? (string)$P['sort'] : 'key';
    $dir = isset($P['dir']) ? strtoupper((string)$P['dir']) : 'ASC';

    $data = array('limit' => $limit, 'start' => $start, 'sort' => $sort, 'dir' => $dir);
    if ($x !== '') { $data['key'] = $x; }

    $resp = ss_run_processor('system/setting/getlist', $data);
    $out = $resp->getResponse();
    $total = isset($out['total']) ? (int)$out['total'] : 0;
    $items = isset($out['results']) ? (array)$out['results'] : array();
    echo json_encode(array('ok' => true, 'action' => 'list', 'total' => $total, 'count' => count($items), 'items' => $items), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return;
}

// ---- GET ----
if ($action === 'get') {
    $key = isset($P['key']) ? (string)$P['key'] : '';
    if ($key === '') { throw new Exception('Для action=get нужен параметр key'); }
    $obj = $modx->getObject('modSystemSetting', array('key' => $key));
    if (!$obj) {
        echo json_encode(array('ok' => false, 'error' => 'Настройка не найдена: ' . $key), JSON_UNESCAPED_UNICODE);
        return;
    }
    echo json_encode(array('ok' => true, 'action' => 'get', 'item' => array(
        'key' => (string)$obj->get('key'),
        'value' => (string)$obj->get('value'),
        'name' => (string)$obj->get('name'),
        'namespace' => (string)$obj->get('namespace'),
        'area' => (string)$obj->get('area'),
        'xtype' => (string)$obj->get('xtype'),
        'islexed' => (int)$obj->get('islexed'),
    )), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return;
}

// ---- CREATE / UPDATE / REMOVE ----
$key = isset($P['key']) ? (string)$P['key'] : '';
if ($key === '') { throw new Exception('Обязателен параметр key для action: ' . $action); }

$obj = $modx->getObject('modSystemSetting', array('key' => $key));
$isNew = !$obj;
$verb = ($action === 'remove') ? 'remove' : ($isNew ? 'create' : 'update');

if ($action === 'remove') {
    if (!$obj) { throw new Exception('Настройка не найдена: ' . $key); }
    if ($dry) {
        echo json_encode(array('dry_run' => true, 'action' => 'remove', 'key' => $key, 'id' => (int)$obj->get('id')), JSON_UNESCAPED_UNICODE);
        return;
    }
    if (ss_processor_exists('system/setting/remove')) {
        ss_run_processor('system/setting/remove', array('key' => $key));
    } else {
        $obj->remove();
        $modx->invokeEvent('OnSettingDelete', array('setting' => &$obj));
        ss_log_manager('setting_remove', 'modSystemSetting', (int)$obj->get('id'));
    }
    echo json_encode(array('ok' => true, 'action' => 'removed', 'key' => $key), JSON_UNESCAPED_UNICODE);
    return;
}

// create / update
$value = isset($P['value']) ? (string)$P['value'] : '';
$name = isset($P['name']) ? (string)$P['name'] : '';
$namespace = isset($P['namespace']) ? (string)$P['namespace'] : '';
$area = isset($P['area']) ? (string)$P['area'] : '';
$xtype = isset($P['xtype']) ? (string)$P['xtype'] : '';
$islexed = isset($P['islexed']) ? (int)$P['islexed'] : 0;

if ($dry) {
    echo json_encode(array('dry_run' => true, 'action' => $verb, 'key' => $key, 'value' => $value, 'name' => $name, 'namespace' => $namespace, 'area' => $area), JSON_UNESCAPED_UNICODE);
    return;
}

$data = array('key' => $key, 'value' => $value);
if ($name !== '') { $data['name'] = $name; }
if ($namespace !== '') { $data['namespace'] = $namespace; }
if ($area !== '') { $data['area'] = $area; }
if ($xtype !== '') { $data['xtype'] = $xtype; }
$data['islexed'] = $islexed;

if ($verb === 'update' && $obj) { $data['id'] = (int)$obj->get('id'); }

try {
    $procAction = 'system/setting/' . ($verb === 'create' ? 'create' : 'update');
    if (ss_processor_exists($procAction)) {
        ss_run_processor($procAction, $data);
        $via = 'processor';
    } else {
        // Резервный путь
        if ($isNew) {
            $obj = $modx->newObject('modSystemSetting');
            $obj->set('key', $key);
        }
        foreach ($data as $k => $v) { $obj->set($k, $v); }
        $obj->save();
        $modx->invokeEvent($isNew ? 'OnSettingBeforeSave' : 'OnSettingBeforeUpdate');
        $modx->invokeEvent($isNew ? 'OnSettingSave' : 'OnSettingUpdate', array('setting' => &$obj));
        ss_log_manager($isNew ? 'setting_create' : 'setting_update', 'modSystemSetting', (int)$obj->get('id'));
        $via = 'direct';
    }
    echo json_encode(array('ok' => true, 'via' => $via, 'action' => ($verb === 'create' ? 'created' : 'updated'), 'key' => $key, 'id' => (int)$obj->get('id')), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    echo json_encode(array('ok' => false, 'error' => $e->getMessage()), JSON_UNESCAPED_UNICODE);
}
