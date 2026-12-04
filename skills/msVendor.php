<?php
// Автор: vectorserver
// skills/msVendor.php — CRUD ПОСТАВЩИКОВ miniShop2 (msVendor)
//
// Таблица: modx_ms2_vendors (name, description, active, rank)
// Связь: modx_modResource (pagetitle — ресурс-страница поставщика)
//
// ПАРАМЕТРЫ (POST поле "p", JSON):
//   action     : "list" | "get" | "create" | "update" | "remove" (default "list")
//   id         : ID поставщика (для get/update/remove)
//   name       : название (обязательно для CRUD)
//   description: описание (необяз.)
//   active     : 1/0 (default 1)
//   rank       : порядок сортировки (default 0)
//   limit, start : пагинация для list (default 20/0)
//   dry_run    : 1 — без сохранения
//
// ЗАПУСК:
//   curl.exe -s -X POST "<API_URL>" -H "X-Api-Token: <TOKEN>" -H "X-Api-User: <API_USER>" `
//     --data-urlencode 'p={"action":"list"}'
//   curl.exe -s -X POST "<API_URL>" -H "X-Api-Token: <TOKEN>" -H "X-Api-User: <API_USER>" `
//     --data-urlencode 'p={"action":"create","name":"Bosch"}'

$P = array();
if (isset($_POST['p'])) {
    $P = json_decode($_POST['p'], true);
    if (!is_array($P)) { throw new Exception('Некорректный JSON в параметре p: ' . json_last_error_msg()); }
}
$action = isset($P['action']) ? (string)$P['action'] : 'list';
$dry = !empty($P['dry_run']);

// ---- Утилиты ----
function mv_run_processor($action, $data) {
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

// ---- LIST ----
if ($action === 'list') {
    $limit = isset($P['limit']) ? (int)$P['limit'] : 20;
    $start = isset($P['start']) ? (int)$P['start'] : 0;
    $sort = isset($P['sort']) ? (string)$P['sort'] : 'id';
    $dir = isset($P['dir']) ? strtoupper((string)$P['dir']) : 'ASC';
    $query = isset($P['query']) ? (string)$P['query'] : '';

    $data = array('limit' => $limit, 'start' => $start, 'sort' => $sort, 'dir' => $dir, 'combo' => false);
    if ($query !== '') { $data['query'] = $query; }

    $resp = mv_run_processor('minishop2/settings/vendor/getlist', $data);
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
    $obj = $modx->getObject('msVendor', $id);
    if (!$obj) {
        echo json_encode(array('ok' => false, 'error' => 'Поставщик не найден: #' . $id), JSON_UNESCAPED_UNICODE);
        return;
    }
    echo json_encode(array('ok' => true, 'action' => 'get', 'item' => array(
        'id' => (int)$obj->get('id'),
        'name' => (string)$obj->get('name'),
        'description' => (string)$obj->get('description'),
        'active' => (int)$obj->get('active'),
        'rank' => (int)$obj->get('rank'),
    )), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return;
}

// ---- REMOVE ----
if ($action === 'remove') {
    $id = isset($P['id']) ? (int)$P['id'] : 0;
    if ($id === 0) { throw new Exception('Для action=remove нужен параметр id'); }
    $obj = $modx->getObject('msVendor', $id);
    if (!$obj) { throw new Exception('Поставщик не найден: #' . $id); }
    if ($dry) {
        echo json_encode(array('dry_run' => true, 'action' => 'remove', 'id' => $id, 'name' => (string)$obj->get('name')), JSON_UNESCAPED_UNICODE);
        return;
    }
    mv_run_processor('minishop2/settings/vendor/remove', array('id' => $id));
    echo json_encode(array('ok' => true, 'action' => 'removed', 'id' => $id, 'name' => (string)$obj->get('name')), JSON_UNESCAPED_UNICODE);
    return;
}

// ---- CREATE / UPDATE ----
$name = isset($P['name']) ? (string)$P['name'] : '';
if ($name === '') { throw new Exception('Обязателен параметр name для action: ' . $action); }

$id = isset($P['id']) ? (int)$P['id'] : 0;
$obj = $id ? $modx->getObject('msVendor', $id) : null;
$isNew = !$obj;
$verb = $isNew ? 'create' : 'update';

$description = isset($P['description']) ? (string)$P['description'] : '';
$active = isset($P['active']) ? (int)$P['active'] : 1;
$rank = isset($P['rank']) ? (int)$P['rank'] : 0;

if ($dry) {
    echo json_encode(array('dry_run' => true, 'action' => $verb, 'name' => $name, 'description' => $description), JSON_UNESCAPED_UNICODE);
    return;
}

$data = array('name' => $name, 'description' => $description, 'active' => $active, 'rank' => $rank);
if ($verb === 'update' && $obj) { $data['id'] = $id; }

try {
    $procAction = 'minishop2/settings/vendor/' . $verb;
    mv_run_processor($procAction, $data);
    echo json_encode(array('ok' => true, 'via' => 'processor', 'action' => ($isNew ? 'created' : 'updated'), 'id' => (int)$obj->get('id'), 'name' => $name), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    echo json_encode(array('ok' => false, 'error' => $e->getMessage()), JSON_UNESCAPED_UNICODE);
}
