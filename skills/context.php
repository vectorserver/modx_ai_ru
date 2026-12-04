<?php
// Автор: vectorserver
// skills/context.php — CRUD КОНТЕКСТОВ (modContext)
//
// ПРАВИЛО ПРОЕКТА:
//   1) Основной путь — штатные процессоры context/create | update | remove | getlist.
//   2) Резервный путь (force_direct=1) — прямой xPDO API.
//
// ПАРАМЕТРЫ (POST поле "p", JSON):
//   action     : "list" | "get" | "create" | "update" | "remove" (default "list")
//   key        : ключ контекста (обязательно для create/update/remove/get)
//   name       : название контекста (для create)
//   desc       : описание (необяз.)
//   start_path : начальный путь (default /)
//   for_mgr    : 1/0 — контекст менеджера (default 0)
//   for_web    : 1/0 — контекст веб (default 1)
//   limit, start : пагинация для list (default 20/0)
//   dry_run    : 1 — без сохранения
//   force_direct: 1 — принудительно прямой API
//
// ЗАПУСК:
//   curl.exe -s -X POST "<API_URL>" -H "X-Api-Token: <TOKEN>" -H "X-Api-User: <API_USER>" `
//     --data-urlencode 'p={"action":"list"}'
//   curl.exe -s -X POST "<API_URL>" -H "X-Api-Token: <TOKEN>" -H "X-Api-User: <API_USER>" `
//     --data-urlencode 'p={"action":"create","key":"api","name":"API","start_path":"/"}'

$P = array();
if (isset($_POST['p'])) {
    $P = json_decode($_POST['p'], true);
    if (!is_array($P)) { throw new Exception('Некорректный JSON в параметре p: ' . json_last_error_msg()); }
}
$action = isset($P['action']) ? (string)$P['action'] : 'list';
$dry = !empty($P['dry_run']);
$forceDirect = !empty($P['force_direct']);

// ---- Утилиты ----
function cx_processor_exists($action) {
    $base = MODX_CORE_PATH . 'model/modx/processors/';
    $action = ltrim($action, '/');
    return is_file($base . $action . '.class.php') || is_file($base . $action . '.php');
}
function cx_run_processor($action, $data) {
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
function cx_log_manager($act, $classKey, $id) {
    global $modx;
    $uid = ($modx->user && $modx->user->get('id')) ? (int)$modx->user->get('id') : null;
    $modx->logManagerAction($act, $classKey, (int)$id, $uid);
}

// ---- LIST ----
if ($action === 'list') {
    $limit = isset($P['limit']) ? (int)$P['limit'] : 20;
    $start = isset($P['start']) ? (int)$P['start'] : 0;
    $sort = isset($P['sort']) ? (string)$P['sort'] : 'key';
    $dir = isset($P['dir']) ? strtoupper((string)$P['dir']) : 'ASC';
    $canEdit = !empty($P['canEdit']);
    $canRemove = !empty($P['canRemove']);
    $canCreate = !empty($P['canCreate']);

    $resp = cx_run_processor('context/getlist', array(
        'limit' => $limit, 'start' => $start, 'sort' => $sort, 'dir' => $dir,
        'canEdit' => $canEdit, 'canRemove' => $canRemove, 'canCreate' => $canCreate,
    ));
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
    $obj = $modx->getObject('modContext', array('key' => $key));
    if (!$obj) {
        echo json_encode(array('ok' => false, 'error' => 'Контекст не найден: ' . $key), JSON_UNESCAPED_UNICODE);
        return;
    }
    echo json_encode(array('ok' => true, 'action' => 'get', 'item' => array(
        'key' => (string)$obj->get('key'),
        'name' => (string)$obj->get('name'),
        'desc' => (string)$obj->get('desc'),
        'start_path' => (string)$obj->get('start_path'),
        'for_mgr' => (int)$obj->get('for_mgr'),
        'for_web' => (int)$obj->get('for_web'),
    )), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return;
}

// ---- REMOVE ----
if ($action === 'remove') {
    $key = isset($P['key']) ? (string)$P['key'] : '';
    if ($key === '') { throw new Exception('Для action=remove нужен параметр key'); }
    $obj = $modx->getObject('modContext', array('key' => $key));
    if (!$obj) { throw new Exception('Контекст не найден: ' . $key); }
    if ($dry) {
        echo json_encode(array('dry_run' => true, 'action' => 'remove', 'key' => $key, 'id' => (int)$obj->get('id')), JSON_UNESCAPED_UNICODE);
        return;
    }
    if (cx_processor_exists('context/remove')) {
        cx_run_processor('context/remove', array('key' => $key));
    } else {
        $obj->remove();
        cx_log_manager('context_remove', 'modContext', (int)$obj->get('id'));
    }
    echo json_encode(array('ok' => true, 'action' => 'removed', 'key' => $key), JSON_UNESCAPED_UNICODE);
    return;
}

// ---- CREATE / UPDATE ----
$key = isset($P['key']) ? (string)$P['key'] : '';
if ($key === '') { throw new Exception('Обязателен параметр key для action: ' . $action); }

$obj = $modx->getObject('modContext', array('key' => $key));
$isNew = !$obj;
$verb = $isNew ? 'create' : 'update';

$name = isset($P['name']) ? (string)$P['name'] : ($isNew ? $key : (string)$obj->get('name'));
$desc = isset($P['desc']) ? (string)$P['desc'] : '';
$startPath = isset($P['start_path']) ? (string)$P['start_path'] : '/';
$forMgr = isset($P['for_mgr']) ? (int)$P['for_mgr'] : 0;
$forWeb = isset($P['for_web']) ? (int)$P['for_web'] : 1;

if ($dry) {
    echo json_encode(array('dry_run' => true, 'action' => $verb, 'key' => $key, 'name' => $name, 'desc' => $desc, 'start_path' => $startPath), JSON_UNESCAPED_UNICODE);
    return;
}

$data = array('key' => $key, 'name' => $name, 'desc' => $desc, 'start_path' => $startPath);
if ($verb === 'update' && $obj) { $data['id'] = (int)$obj->get('id'); }
// for_mgr / for_web — специальные поля процессора
if ($isNew) {
    $data['for_mgr'] = $forMgr;
    $data['for_web'] = $forWeb;
}

try {
    $procAction = 'context/' . $verb;
    if (!$forceDirect && cx_processor_exists($procAction)) {
        cx_run_processor($procAction, $data);
        $via = 'processor';
    } else {
        if ($isNew) {
            $obj = $modx->newObject('modContext');
            $obj->set('key', $key);
        }
        $obj->set('name', $name);
        $obj->set('desc', $desc);
        $obj->set('start_path', $startPath);
        $obj->set('for_mgr', $forMgr);
        $obj->set('for_web', $forWeb);
        $obj->save();
        cx_log_manager($isNew ? 'context_create' : 'context_update', 'modContext', (int)$obj->get('id'));
        $via = 'direct';
    }
    echo json_encode(array('ok' => true, 'via' => $via, 'action' => ($isNew ? 'created' : 'updated'), 'key' => $key, 'id' => (int)$obj->get('id')), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    echo json_encode(array('ok' => false, 'error' => $e->getMessage()), JSON_UNESCAPED_UNICODE);
}
