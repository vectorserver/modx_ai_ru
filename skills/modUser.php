<?php
// Автор: vectorserver
// skills/modUser.php — CRUD ПОЛЬЗОВАТЕЛЕЙ (modUser)
//
// ПРАВИЛО ПРОЕКТА:
//   1) Основной путь — штатные процессоры security/user/create | update | remove | getlist.
//   2) Резервный путь (force_direct=1) — прямой xPDO API.
//
// ПАРАМЕТРЫ (POST поле "p", JSON):
//   action     : "list" | "get" | "create" | "update" | "remove" (default "list")
//   username   : имя пользователя (обязательно для CRUD)
//   password   : пароль (для create, необяз. для update)
//   email      : email
//   fullname   : полное имя
//   phone      : телефон
//   role       : ID роли (default 0)
//   blocked    : 1/0 (default 0)
//   disabled   : 1/0 (default 0)
//   lastlogin  : дата последнего входа (YYYY-MM-DD HH:MM:SS)
//   limit, start : пагинация для list (default 20/0)
//   dry_run    : 1 — без сохранения
//   force_direct: 1 — принудительно прямой API
//
// ЗАПУСК:
//   curl.exe -s -X POST "<API_URL>" -H "X-Api-Token: <TOKEN>" -H "X-Api-User: <API_USER>" `
//     --data-urlencode 'p={"action":"list"}'
//   curl.exe -s -X POST "<API_URL>" -H "X-Api-Token: <TOKEN>" -H "X-Api-User: <API_USER>" `
//     --data-urlencode 'p={"action":"create","username":"operator","password":"pass123","email":"op@site.ru","fullname":"Оператор"}'

$P = array();
if (isset($_POST['p'])) {
    $P = json_decode($_POST['p'], true);
    if (!is_array($P)) { throw new Exception('Некорректный JSON в параметре p: ' . json_last_error_msg()); }
}
$action = isset($P['action']) ? (string)$P['action'] : 'list';
$dry = !empty($P['dry_run']);
$forceDirect = !empty($P['force_direct']);

// ---- Утилиты ----
function mu_processor_exists($action) {
    $base = MODX_CORE_PATH . 'model/modx/processors/';
    $action = ltrim($action, '/');
    return is_file($base . $action . '.class.php') || is_file($base . $action . '.php');
}
function mu_run_processor($action, $data) {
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
function mu_log_manager($act, $classKey, $id) {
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
    $username = isset($P['username']) ? (string)$P['username'] : '';

    $data = array('limit' => $limit, 'start' => $start, 'sort' => $sort, 'dir' => $dir);
    if ($username !== '') { $data['username'] = $username; }

    $resp = mu_run_processor('security/user/getlist', $data);
    $out = $resp->getResponse();
    $total = isset($out['total']) ? (int)$out['total'] : 0;
    $items = isset($out['results']) ? (array)$out['results'] : array();
    echo json_encode(array('ok' => true, 'action' => 'list', 'total' => $total, 'count' => count($items), 'items' => $items), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return;
}

// ---- GET ----
if ($action === 'get') {
    $username = isset($P['username']) ? (string)$P['username'] : '';
    if ($username === '') { throw new Exception('Для action=get нужен параметр username'); }
    $obj = $modx->getObject('modUser', array('username' => $username));
    if (!$obj) {
        echo json_encode(array('ok' => false, 'error' => 'Пользователь не найден: ' . $username), JSON_UNESCAPED_UNICODE);
        return;
    }
    echo json_encode(array('ok' => true, 'action' => 'get', 'item' => array(
        'id' => (int)$obj->get('id'),
        'username' => (string)$obj->get('username'),
        'email' => (string)$obj->get('email'),
        'fullname' => (string)$obj->get('fullname'),
        'phone' => (string)$obj->get('phone'),
        'role' => (int)$obj->get('role'),
        'blocked' => (int)$obj->get('blocked'),
        'disabled' => (int)$obj->get('disabled'),
        'lastlogin' => (string)$obj->get('lastlogin'),
        'createdon' => (string)$obj->get('createdon'),
    )), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return;
}

// ---- REMOVE ----
if ($action === 'remove') {
    $username = isset($P['username']) ? (string)$P['username'] : '';
    if ($username === '') { throw new Exception('Для action=remove нужен параметр username'); }
    $obj = $modx->getObject('modUser', array('username' => $username));
    if (!$obj) { throw new Exception('Пользователь не найден: ' . $username); }
    if ($dry) {
        echo json_encode(array('dry_run' => true, 'action' => 'remove', 'username' => $username, 'id' => (int)$obj->get('id')), JSON_UNESCAPED_UNICODE);
        return;
    }
    if (mu_processor_exists('security/user/remove')) {
        mu_run_processor('security/user/remove', array('id' => (int)$obj->get('id')));
    } else {
        $obj->remove();
        mu_log_manager('user_remove', 'modUser', (int)$obj->get('id'));
    }
    echo json_encode(array('ok' => true, 'action' => 'removed', 'username' => $username), JSON_UNESCAPED_UNICODE);
    return;
}

// ---- CREATE / UPDATE ----
$username = isset($P['username']) ? (string)$P['username'] : '';
if ($username === '') { throw new Exception('Обязателен параметр username для action: ' . $action); }

$obj = $modx->getObject('modUser', array('username' => $username));
$isNew = !$obj;
$verb = $isNew ? 'create' : 'update';

$email = isset($P['email']) ? (string)$P['email'] : '';
$fullname = isset($P['fullname']) ? (string)$P['fullname'] : '';
$phone = isset($P['phone']) ? (string)$P['phone'] : '';
$role = isset($P['role']) ? (int)$P['role'] : 0;
$blocked = isset($P['blocked']) ? (int)$P['blocked'] : 0;
$disabled = isset($P['disabled']) ? (int)$P['disabled'] : 0;
$password = isset($P['password']) ? (string)$P['password'] : '';

if ($dry) {
    echo json_encode(array('dry_run' => true, 'action' => $verb, 'username' => $username, 'email' => $email, 'fullname' => $fullname, 'role' => $role), JSON_UNESCAPED_UNICODE);
    return;
}

$data = array('username' => $username, 'email' => $email, 'fullname' => $fullname, 'phone' => $phone);
if ($isNew && $password !== '') { $data['password'] = $password; }
$data['role'] = $role;
$data['blocked'] = $blocked;
$data['disabled'] = $disabled;
if ($verb === 'update' && $obj) { $data['id'] = (int)$obj->get('id'); }

try {
    $procAction = 'security/user/' . $verb;
    if (!$forceDirect && mu_processor_exists($procAction)) {
        mu_run_processor($procAction, $data);
        $via = 'processor';
    } else {
        if ($isNew) {
            $obj = $modx->newObject('modUser');
            $obj->set('username', $username);
            if ($password !== '') { $obj->setPassword($password); }
        }
        $obj->set('email', $email);
        $obj->set('fullname', $fullname);
        $obj->set('phone', $phone);
        $obj->set('role', $role);
        $obj->set('blocked', $blocked);
        $obj->set('disabled', $disabled);
        $obj->save();
        mu_log_manager($isNew ? 'user_create' : 'user_update', 'modUser', (int)$obj->get('id'));
        $via = 'direct';
    }
    echo json_encode(array('ok' => true, 'via' => $via, 'action' => ($isNew ? 'created' : 'updated'), 'username' => $username, 'id' => (int)$obj->get('id')), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    echo json_encode(array('ok' => false, 'error' => $e->getMessage()), JSON_UNESCAPED_UNICODE);
}
