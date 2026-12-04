<?php
// Автор: vectorserver
// skills/msField.php — CRUD ПОЛЕЙ msfieldsmanager (msfmField, msfmFieldset, msfmStorage)
//
// Таблицы:
//   modx_msfm_field — поля (name, type, required, etc.)
//   modx_msfm_fieldset — наборы полей
//   modx_msfm_storage — хранилища
//   modx_msfm_storagemember — члены хранилищ
//   modx_msfm_tab — вкладки
//
// ПАРАМЕТРЫ (POST поле "p", JSON):
//   action     : "list" | "get" | "create" | "update" | "remove" (default "list")
//   type       : "field" | "fieldset" | "storage" (default "field")
//   id         : ID записи (для get/update/remove)
//   name       : имя (обязательно для CRUD)
//   type       : тип поля (text, number, select, etc.)
//   required   : 1/0 (default 0)
//   limit, start : пагинация (default 20/0)
//   dry_run    : 1 — без сохранения
//
// ЗАПУСК:
//   curl.exe -s -X POST "<API_URL>" -H "X-Api-Token: <TOKEN>" -H "X-Api-User: <API_USER>" `
//     --data-urlencode 'p={"action":"list","type":"field"}'

$P = array();
if (isset($_POST['p'])) {
    $P = json_decode($_POST['p'], true);
    if (!is_array($P)) { throw new Exception('Некорректный JSON в параметре p: ' . json_last_error_msg()); }
}
$action = isset($P['action']) ? (string)$P['action'] : 'list';
$subType = isset($P['type']) ? (string)$P['type'] : 'field';
$dry = !empty($P['dry_run']);

// ---- Утилиты ----
function mf_run_processor($action, $data) {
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

$classMap = array('field' => 'msfmField', 'fieldset' => 'msfmFieldset', 'storage' => 'msfmStorage');
$procPrefix = array('field' => 'msfmfield', 'fieldset' => 'msfmfieldset', 'storage' => 'msfmstorage');

// ---- LIST ----
if ($action === 'list') {
    $limit = isset($P['limit']) ? (int)$P['limit'] : 20;
    $start = isset($P['start']) ? (int)$P['start'] : 0;
    $className = isset($classMap[$subType]) ? $classMap[$subType] : 'msfmField';

    $total = $modx->getCount($className);
    $c = $modx->newQuery($className);
    $c->limit($limit, $start);
    $c->sortby('id', 'ASC');
    $items = $c->getCollectionIterator();
    $result = array();
    foreach ($items as $item) { $result[] = $item->toArray(); }

    echo json_encode(array('ok' => true, 'action' => 'list', 'type' => $subType, 'total' => $total, 'count' => count($result), 'items' => $result), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return;
}

// ---- GET ----
if ($action === 'get') {
    $id = isset($P['id']) ? (int)$P['id'] : 0;
    if ($id === 0) { throw new Exception('Для action=get нужен параметр id'); }
    $className = isset($classMap[$subType]) ? $classMap[$subType] : 'msfmField';
    $obj = $modx->getObject($className, $id);
    if (!$obj) {
        echo json_encode(array('ok' => false, 'error' => 'Запись не найдена: #' . $id), JSON_UNESCAPED_UNICODE);
        return;
    }
    echo json_encode(array('ok' => true, 'action' => 'get', 'type' => $subType, 'item' => $obj->toArray()), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return;
}

// ---- REMOVE ----
if ($action === 'remove') {
    $id = isset($P['id']) ? (int)$P['id'] : 0;
    if ($id === 0) { throw new Exception('Для action=remove нужен параметр id'); }
    $className = isset($classMap[$subType]) ? $classMap[$subType] : 'msfmField';
    $obj = $modx->getObject($className, $id);
    if (!$obj) { throw new Exception('Запись не найдена: #' . $id); }
    if ($dry) {
        echo json_encode(array('dry_run' => true, 'action' => 'remove', 'type' => $subType, 'id' => $id), JSON_UNESCAPED_UNICODE);
        return;
    }
    $obj->remove();
    echo json_encode(array('ok' => true, 'action' => 'removed', 'type' => $subType, 'id' => $id), JSON_UNESCAPED_UNICODE);
    return;
}

// ---- CREATE / UPDATE ----
$name = isset($P['name']) ? (string)$P['name'] : '';
if ($name === '') { throw new Exception('Обязателен параметр name для action: ' . $action); }

$id = isset($P['id']) ? (int)$P['id'] : 0;
$className = isset($classMap[$subType]) ? $classMap[$subType] : 'msfmField';
$obj = $id ? $modx->getObject($className, $id) : null;
$isNew = !$obj;
$verb = $isNew ? 'create' : 'update';

$fieldType = isset($P['field_type']) ? (string)$P['field_type'] : 'text';
$required = isset($P['required']) ? (int)$P['required'] : 0;

if ($dry) {
    echo json_encode(array('dry_run' => true, 'action' => $verb, 'type' => $subType, 'name' => $name), JSON_UNESCAPED_UNICODE);
    return;
}

$data = array('name' => $name, 'field_type' => $fieldType, 'required' => $required);
if ($verb === 'update' && $obj) { $data['id'] = $id; }

try {
    $prefix = isset($procPrefix[$subType]) ? $procPrefix[$subType] : 'msfmfield';
    $procAction = $prefix . '/' . $verb;
    mf_run_processor($procAction, $data);
    echo json_encode(array('ok' => true, 'via' => 'processor', 'action' => ($isNew ? 'created' : 'updated'), 'type' => $subType, 'id' => (int)$obj->get('id'), 'name' => $name), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    echo json_encode(array('ok' => false, 'error' => $e->getMessage()), JSON_UNESCAPED_UNICODE);
}
