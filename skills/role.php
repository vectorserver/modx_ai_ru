<?php
// Автор: vectorserver
// skills/role.php — CRUD РОЛЕЙ ПОЛЬЗОВАТЕЛЕЙ (modUserGroupRole)
//
// ПРАВИЛО ПРОЕКТА:
//   1) Основной путь — штатные процессоры security/role/create | update | remove | getlist.
//   2) Резервный путь (force_direct=1) — прямой xPDO API.
//
// ПАРАМЕТРЫ (POST поле "p", JSON):
//   action     : "list" | "get" | "create" | "update" | "remove" (default "list")
//   name       : имя роли (обязательно для CRUD)
//   description: описание роли (необяз.)
//   limit, start : пагинация для list (default 20/0)
//   dry_run    : 1 — без сохранения
//   force_direct: 1 — принудительно прямой API
//
// ЗАПУСК:
//   curl.exe -s -X POST "<API_URL>" -H "X-Api-Token: <TOKEN>" -H "X-Api-User: <API_USER>" `
//     --data-urlencode 'p={"action":"list"}'
//   curl.exe -s -X POST "<API_URL>" -H "X-Api-Token: <TOKEN>" -H "X-Api-User: <API_USER>" `
//     --data-urlencode 'p={"action":"create","name":"Оператор","description":"Права на контент"}'

$P = array();
if (isset($_POST['p'])) {
    $P = json_decode($_POST['p'], true);
    if (!is_array($P)) { throw new Exception('Некорректный JSON в параметре p: ' . json_last_error_msg()); }
}
$action = isset($P['action']) ? (string)$P['action'] : 'list';
$dry = !empty($P['dry_run']);
$forceDirect = !empty($P['force_direct']);

// ---- Утилиты ----
function rl_processor_exists($action) {
    $base = MODX_CORE_PATH . 'model/modx/processors/';
    $action = ltrim($action, '/');
    return is_file($base . $action . '.class.php') || is_file($base . $action . '.php');
}
function rl_run_processor($action, $data) {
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
function rl_log_manager($act, $classKey, $id) {
    global $modx;
    $uid = ($modx->user && $modx->user->get('id')) ? (int)$modx->user->get('id') : null;
    $modx->logManagerAction($act, $classKey, (int)$id, $uid);
}

// ---- LIST ----
if ($action === 'list') {
    $limit = isset($P['limit']) ? (int)$P['limit'] : 20;
    $start = isset($P['start']) ? (int)$P['start'] : 0;
    $sort = isset($P['sort']) ? (string)$P['sort'] : 'id';
    $dir = isset($P['dir']) ? strtoupper((string)$P['dir']) : 'ASC';

    $resp = rl_run_processor('security/role/getlist', array('limit' => $limit, 'start' => $start, 'sort' => $sort, 'dir' => $dir));
    $out = $resp->getResponse();
    $total = isset($out['total']) ? (int)$out['total'] : 0;
    $items = isset($out['results']) ? (array)$out['results'] : array();
    echo json_encode(array('ok' => true, 'action' => 'list', 'total' => $total, 'count' => count($items), 'items' => $items), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return;
}

// ---- GET ----
if ($action === 'get') {
    $name = isset($P['name']) ? (string)$P['name'] : '';
    if ($name === '') { throw new Exception('Для action=get нужен параметр name'); }
    $obj = $modx->getObject('modUserGroupRole', array('name' => $name));
    if (!$obj) {
        echo json_encode(array('ok' => false, 'error' => 'Роль не найдена: ' . $name), JSON_UNESCAPED_UNICODE);
        return;
    }
    echo json_encode(array('ok' => true, 'action' => 'get', 'item' => array(
        'id' => (int)$obj->get('id'),
        'name' => (string)$obj->get('name'),
        'description' => (string)$obj->get('description'),
    )), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return;
}

// ---- REMOVE ----
if ($action === 'remove') {
    $name = isset($P['name']) ? (string)$P['name'] : '';
    if ($name === '') { throw new Exception('Для action=remove нужен параметр name'); }
    $obj = $modx->getObject('modUserGroupRole', array('name' => $name));
    if (!$obj) { throw new Exception('Роль не найдена: ' . $name); }
    if ($dry) {
        echo json_encode(array('dry_run' => true, 'action' => 'remove', 'name' => $name, 'id' => (int)$obj->get('id')), JSON_UNESCAPED_UNICODE);
        return;
    }
    if (rl_processor_exists('security/role/remove')) {
        rl_run_processor('security/role/remove', array('id' => (int)$obj->get('id')));
    } else {
        $obj->remove();
        rl_log_manager('role_remove', 'modUserGroupRole', (int)$obj->get('id'));
    }
    echo json_encode(array('ok' => true, 'action' => 'removed', 'name' => $name), JSON_UNESCAPED_UNICODE);
    return;
}

// ---- CREATE / UPDATE ----
$name = isset($P['name']) ? (string)$P['name'] : '';
if ($name === '') { throw new Exception('Обязателен параметр name для action: ' . $action); }

$obj = $modx->getObject('modUserGroupRole', array('name' => $name));
$isNew = !$obj;
$verb = $isNew ? 'create' : 'update';

$description = isset($P['description']) ? (string)$P['description'] : '';

if ($dry) {
    echo json_encode(array('dry_run' => true, 'action' => $verb, 'name' => $name, 'description' => $description), JSON_UNESCAPED_UNICODE);
    return;
}

$data = array('name' => $name, 'description' => $description);
if ($verb === 'update' && $obj) { $data['id'] = (int)$obj->get('id'); }

try {
    $procAction = 'security/role/' . $verb;
    if (!$forceDirect && rl_processor_exists($procAction)) {
        rl_run_processor($procAction, $data);
        $via = 'processor';
    } else {
        if ($isNew) {
            $obj = $modx->newObject('modUserGroupRole');
            $obj->set('name', $name);
        }
        $obj->set('description', $description);
        $obj->save();
        rl_log_manager($isNew ? 'role_create' : 'role_update', 'modUserGroupRole', (int)$obj->get('id'));
        $via = 'direct';
    }
    echo json_encode(array('ok' => true, 'via' => $via, 'action' => ($isNew ? 'created' : 'updated'), 'name' => $name, 'id' => (int)$obj->get('id')), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    echo json_encode(array('ok' => false, 'error' => $e->getMessage()), JSON_UNESCAPED_UNICODE);
}
