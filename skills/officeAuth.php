<?php
// Автор: vectorserver
// skills/officeAuth.php — АВТОРИЗАЦИЯ Office (officeAuth)
//
// Компонент office — офисное дополнение MODX.
// Таблицы: modx_office_* (авторизация, профили, minishop2 интеграция)
// Сниппеты: Office, OfficeAuth, OfficeMinishop2, OfficeProfile, OfficeRemoteAuth, OfficeRemoteServer
// Плагины: plugin.office.auth.php, plugin.office.php, plugin.office.profile.php
//
// ПАРАМЕТРЫ (POST поле "p", JSON):
//   action     : "list" | "get" | "create" | "update" | "remove" (default "list")
//   type       : "auth" | "profile" | "minishop2" (default "auth")
//   id         : ID записи (для get/update/remove)
//   username   : имя пользователя (для auth)
//   email      : email (для auth)
//   fullname   : полное имя (для profile)
//   limit, start : пагинация (default 20/0)
//   dry_run    : 1 — без сохранения
//
// ЗАПУСК:
//   curl.exe -s -X POST "<API_URL>" -H "X-Api-Token: <TOKEN>" -H "X-Api-User: <API_USER>" `
//     --data-urlencode 'p={"action":"list","type":"auth"}'

$P = array();
if (isset($_POST['p'])) {
    $P = json_decode($_POST['p'], true);
    if (!is_array($P)) { throw new Exception('Некорректный JSON в параметре p: ' . json_last_error_msg()); }
}
$action = isset($P['action']) ? (string)$P['action'] : 'list';
$subType = isset($P['type']) ? (string)$P['type'] : 'auth';
$dry = !empty($P['dry_run']);

// ---- Утилиты ----
function of_run_processor($action, $data) {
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

$classMap = array('auth' => 'modOfficeAuth', 'profile' => 'modUserProfile', 'minishop2' => 'modOfficeMinishop2');

// ---- LIST ----
if ($action === 'list') {
    $limit = isset($P['limit']) ? (int)$P['limit'] : 20;
    $start = isset($P['start']) ? (int)$P['start'] : 0;

    if ($subType === 'auth') {
        $resp = of_run_processor('office/auth/getlist', array('limit' => $limit, 'start' => $start));
    } elseif ($subType === 'profile') {
        $resp = of_run_processor('office/profile/getlist', array('limit' => $limit, 'start' => $start));
    } else {
        $resp = of_run_processor('office/minishop2/getlist', array('limit' => $limit, 'start' => $start));
    }

    $out = $resp->getResponse();
    $total = isset($out['total']) ? (int)$out['total'] : 0;
    $items = isset($out['results']) ? (array)$out['results'] : array();
    echo json_encode(array('ok' => true, 'action' => 'list', 'type' => $subType, 'total' => $total, 'count' => count($items), 'items' => $items), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return;
}

// ---- GET ----
if ($action === 'get') {
    $id = isset($P['id']) ? (int)$P['id'] : 0;
    if ($id === 0) { throw new Exception('Для action=get нужен параметр id'); }

    if ($subType === 'auth') {
        $resp = of_run_processor('office/auth/get', array('id' => $id));
    } elseif ($subType === 'profile') {
        $resp = of_run_processor('office/profile/get', array('id' => $id));
    } else {
        $resp = of_run_processor('office/minishop2/get', array('id' => $id));
    }

    $out = $resp->getResponse();
    echo json_encode(array('ok' => true, 'action' => 'get', 'type' => $subType, 'item' => $out), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return;
}

// ---- REMOVE ----
if ($action === 'remove') {
    $id = isset($P['id']) ? (int)$P['id'] : 0;
    if ($id === 0) { throw new Exception('Для action=remove нужен параметр id'); }

    if ($subType === 'auth') {
        $resp = of_run_processor('office/auth/remove', array('id' => $id));
    } elseif ($subType === 'profile') {
        $resp = of_run_processor('office/profile/remove', array('id' => $id));
    } else {
        $resp = of_run_processor('office/minishop2/remove', array('id' => $id));
    }

    echo json_encode(array('ok' => true, 'action' => 'removed', 'type' => $subType, 'id' => $id), JSON_UNESCAPED_UNICODE);
    return;
}

// ---- CREATE / UPDATE ----
$username = isset($P['username']) ? (string)$P['username'] : '';
if ($username === '' && $subType === 'auth') { throw new Exception('Обязателен параметр username для auth'); }

$id = isset($P['id']) ? (int)$P['id'] : 0;
$verb = $id ? 'update' : 'create';

$email = isset($P['email']) ? (string)$P['email'] : '';
$fullname = isset($P['fullname']) ? (string)$P['fullname'] : '';

if ($dry) {
    echo json_encode(array('dry_run' => true, 'action' => $verb, 'type' => $subType, 'username' => $username, 'email' => $email), JSON_UNESCAPED_UNICODE);
    return;
}

$data = array('username' => $username, 'email' => $email, 'fullname' => $fullname);
if ($id) { $data['id'] = $id; }

try {
    $procAction = 'office/' . $subType . '/' . $verb;
    of_run_processor($procAction, $data);
    echo json_encode(array('ok' => true, 'via' => 'processor', 'action' => ($id ? 'updated' : 'created'), 'type' => $subType, 'id' => $id), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    echo json_encode(array('ok' => false, 'error' => $e->getMessage()), JSON_UNESCAPED_UNICODE);
}
