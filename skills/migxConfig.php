<?php
// Автор: vectorserver
// skills/migxConfig.php — CRUD MIGX-КОНФИГУРАЦИЙ (migxConfig)
//
// Таблица: modx_migx_configs (name, formtabs, columns, category, extended, permissions и др.)
// Связи: migx_formtabs -> migx_formtab_fields
//
// ПАРАМЕТРЫ (POST поле "p", JSON):
//   action     : "list" | "get" | "create" | "update" | "remove" (default "list")
//   id         : ID конфига (для get/update/remove)
//   name       : имя конфига (обязательно для CRUD)
//   formtabs   : JSON-строка вкладок формы
//   columns    : JSON-строка колонок таблицы
//   category   : категория (необяз.)
//   fields     : JSON-строка полей (альтернатива formtabs)
//   limit, start : пагинация для list (default 20/0)
//   dry_run    : 1 — без сохранения
//
// ЗАПУСК:
//   curl.exe -s -X POST "<API_URL>" -H "X-Api-Token: <TOKEN>" -H "X-Api-User: <API_USER>" `
//     --data-urlencode 'p={"action":"list"}'
//   curl.exe -s -X POST "<API_URL>" -H "X-Api-Token: <TOKEN>" -H "X-Api-User: <API_USER>" `
//     --data-urlencode 'p={"action":"get","id":1}'

$P = array();
if (isset($_POST['p'])) {
    $P = json_decode($_POST['p'], true);
    if (!is_array($P)) { throw new Exception('Некорректный JSON в параметре p: ' . json_last_error_msg()); }
}
$action = isset($P['action']) ? (string)$P['action'] : 'list';
$dry = !empty($P['dry_run']);

// ---- Утилиты ----
function mg_processor_exists($action) {
    $base = MODX_CORE_PATH . 'model/modx/processors/';
    $action = ltrim($action, '/');
    return is_file($base . $action . '.class.php') || is_file($base . $action . '.php');
}
function mg_run_processor($action, $data) {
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
function mg_props($v) {
    if ($v === null || $v === '') { return null; }
    if (is_array($v)) { return $v; }
    $j = json_decode((string)$v, true);
    return is_array($j) ? $j : null;
}

// ---- LIST ----
if ($action === 'list') {
    $limit = isset($P['limit']) ? (int)$P['limit'] : 20;
    $start = isset($P['start']) ? (int)$P['start'] : 0;
    $sort = isset($P['sort']) ? (string)$P['sort'] : 'id';
    $dir = isset($P['dir']) ? strtoupper((string)$P['dir']) : 'ASC';

    $resp = mg_run_processor('migx/migxconfigs/getlist', array('limit' => $limit, 'start' => $start, 'sort' => $sort, 'dir' => $dir));
    $out = $resp->getResponse();
    $total = isset($out['total']) ? (int)$out['total'] : 0;
    $items = isset($out['results']) ? (array)$out['results'] : array();
    echo json_encode(array('ok' => true, 'action' => 'list', 'total' => $total, 'count' => count($items), 'items' => $items), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return;
}

// ---- GET ----
if ($action === 'get') {
    $id = isset($P['id']) ? (int)$P['id'] : 0;
    if ($id === 0) { throw new Exception('Для action=get нужен параметр id'); }
    $obj = $modx->getObject('migxConfig', $id);
    if (!$obj) {
        echo json_encode(array('ok' => false, 'error' => 'MIGX-конфиг не найден: #' . $id), JSON_UNESCAPED_UNICODE);
        return;
    }

    // Парсим JSON-поля
    $formtabs = mg_props($obj->get('formtabs'));
    $columns = mg_props($obj->get('columns'));
    $extended = mg_props($obj->get('extended'));
    $permissions = mg_props($obj->get('permissions'));
    $fieldPermissions = mg_props($obj->get('fieldpermissions'));

    echo json_encode(array('ok' => true, 'action' => 'get', 'item' => array(
        'id' => (int)$obj->get('id'),
        'name' => (string)$obj->get('name'),
        'formtabs' => $formtabs,
        'columns' => $columns,
        'category' => (string)$obj->get('category'),
        'extended' => $extended,
        'permissions' => $permissions,
        'fieldpermissions' => $fieldPermissions,
        'contextmenus' => mg_props($obj->get('contextmenus')),
        'actionbuttons' => mg_props($obj->get('actionbuttons')),
        'columnbuttons' => mg_props($obj->get('columnbuttons')),
        'filters' => mg_props($obj->get('filters')),
        'createdby' => (int)$obj->get('createdby'),
        'createdon' => (string)$obj->get('createdon'),
        'editedby' => (int)$obj->get('editedby'),
        'editedon' => (string)$obj->get('editedon'),
        'deleted' => (int)$obj->get('deleted'),
        'published' => (int)$obj->get('published'),
    )), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return;
}

// ---- REMOVE ----
if ($action === 'remove') {
    $id = isset($P['id']) ? (int)$P['id'] : 0;
    if ($id === 0) { throw new Exception('Для action=remove нужен параметр id'); }
    $obj = $modx->getObject('migxConfig', $id);
    if (!$obj) { throw new Exception('MIGX-конфиг не найден: #' . $id); }
    if ($dry) {
        echo json_encode(array('dry_run' => true, 'action' => 'remove', 'id' => $id, 'name' => (string)$obj->get('name')), JSON_UNESCAPED_UNICODE);
        return;
    }
    if (mg_processor_exists('migx/migxconfigs/remove')) {
        mg_run_processor('migx/migxconfigs/remove', array('id' => $id));
    } else {
        $obj->remove();
    }
    echo json_encode(array('ok' => true, 'action' => 'removed', 'id' => $id, 'name' => (string)$obj->get('name')), JSON_UNESCAPED_UNICODE);
    return;
}

// ---- CREATE / UPDATE ----
$name = isset($P['name']) ? (string)$P['name'] : '';
if ($name === '') { throw new Exception('Обязателен параметр name для action: ' . $action); }

$id = isset($P['id']) ? (int)$P['id'] : 0;
$obj = $id ? $modx->getObject('migxConfig', $id) : null;
$isNew = !$obj;
$verb = $isNew ? 'create' : 'update';

$formtabs = isset($P['formtabs']) ? (is_array($P['formtabs']) ? json_encode($P['formtabs'], JSON_UNESCAPED_UNICODE) : (string)$P['formtabs']) : '';
$columns = isset($P['columns']) ? (is_array($P['columns']) ? json_encode($P['columns'], JSON_UNESCAPED_UNICODE) : (string)$P['columns']) : '';
$category = isset($P['category']) ? (string)$P['category'] : '';
$extended = isset($P['extended']) ? (is_array($P['extended']) ? json_encode($P['extended'], JSON_UNESCAPED_UNICODE) : (string)$P['extended']) : '';
$permissions = isset($P['permissions']) ? (is_array($P['permissions']) ? json_encode($P['permissions'], JSON_UNESCAPED_UNICODE) : (string)$P['permissions']) : '';

if ($dry) {
    echo json_encode(array('dry_run' => true, 'action' => $verb, 'name' => $name, 'category' => $category), JSON_UNESCAPED_UNICODE);
    return;
}

$data = array('name' => $name, 'formtabs' => $formtabs, 'columns' => $columns, 'category' => $category, 'extended' => $extended, 'permissions' => $permissions);
if ($verb === 'update' && $obj) { $data['id'] = $id; }

try {
    $procAction = 'migx/migxconfigs/update';
    if ($isNew) { $procAction = 'migx/migxconfigs/create'; }
    if (mg_processor_exists($procAction)) {
        mg_run_processor($procAction, $data);
    } else {
        if ($isNew) {
            $obj = $modx->newObject('migxConfig');
            $obj->set('name', $name);
        }
        $obj->set('formtabs', $formtabs);
        $obj->set('columns', $columns);
        $obj->set('category', $category);
        $obj->set('extended', $extended);
        $obj->set('permissions', $permissions);
        $obj->save();
    }
    echo json_encode(array('ok' => true, 'via' => 'processor', 'action' => ($isNew ? 'created' : 'updated'), 'id' => (int)$obj->get('id'), 'name' => $name), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    echo json_encode(array('ok' => false, 'error' => $e->getMessage()), JSON_UNESCAPED_UNICODE);
}
