<?php
// Автор: vectorserver
// skills/resourceGroup.php — CRUD ГРУПП РЕСУРСОВ (modResourceGroup)
//
// ПРАВИЛО ПРОЕКТА:
//   1) Основной путь — штатные процессоры security/resourcegroup/create | update | remove | getlist.
//   2) Резервный путь (force_direct=1) — прямой xPDO API.
//
// ПАРАМЕТРЫ (POST поле "p", JSON):
//   action     : "list" | "get" | "create" | "update" | "remove" (default "list")
//   name       : имя группы ресурсов (обязательно для CRUD)
//   description: описание (необяз.)
//   resources  : CSV или JSON массив ID ресурсов в группе
//   limit, start : пагинация для list (default 20/0)
//   dry_run    : 1 — без сохранения
//   force_direct: 1 — принудительно прямой API
//
// ЗАПУСК:
//   curl.exe -s -X POST "<API_URL>" -H "X-Api-Token: <TOKEN>" -H "X-Api-User: <API_USER>" `
//     --data-urlencode 'p={"action":"list"}'
//   curl.exe -s -X POST "<API_URL>" -H "X-Api-Token: <TOKEN>" -H "X-Api-User: <API_USER>" `
//     --data-urlencode 'p={"action":"create","name":"Админские","resources":"1,2,3"}'

$P = array();
if (isset($_POST['p'])) {
    $P = json_decode($_POST['p'], true);
    if (!is_array($P)) { throw new Exception('Некорректный JSON в параметре p: ' . json_last_error_msg()); }
}
$action = isset($P['action']) ? (string)$P['action'] : 'list';
$dry = !empty($P['dry_run']);
$forceDirect = !empty($P['force_direct']);

// ---- Утилиты ----
function rg_processor_exists($action) {
    $base = MODX_CORE_PATH . 'model/modx/processors/';
    $action = ltrim($action, '/');
    return is_file($base . $action . '.class.php') || is_file($base . $action . '.php');
}
function rg_run_processor($action, $data) {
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
function rg_log_manager($act, $classKey, $id) {
    global $modx;
    $uid = ($modx->user && $modx->user->get('id')) ? (int)$modx->user->get('id') : null;
    $modx->logManagerAction($act, $classKey, (int)$id, $uid);
}
function rg_list($v) {
    if ($v === null || $v === '') { return array(); }
    if (is_array($v)) { return array_values($v); }
    $v = trim((string)$v);
    if ($v === '') { return array(); }
    $j = json_decode($v, true);
    if (is_array($j)) { return array_values($j); }
    return array_map('intval', explode(',', $v));
}

// ---- LIST ----
if ($action === 'list') {
    $limit = isset($P['limit']) ? (int)$P['limit'] : 20;
    $start = isset($P['start']) ? (int)$P['start'] : 0;
    $sort = isset($P['sort']) ? (string)$P['sort'] : 'id';
    $dir = isset($P['dir']) ? strtoupper((string)$P['dir']) : 'ASC';

    $resp = rg_run_processor('security/resourcegroup/getlist', array('limit' => $limit, 'start' => $start, 'sort' => $sort, 'dir' => $dir));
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
    $obj = $modx->getObject('modResourceGroup', array('name' => $name));
    if (!$obj) {
        echo json_encode(array('ok' => false, 'error' => 'Группа ресурсов не найдена: ' . $name), JSON_UNESCAPED_UNICODE);
        return;
    }
    // Получаем ресурсы в группе
    $resources = rg_list($obj->get('resources'));
    echo json_encode(array('ok' => true, 'action' => 'get', 'item' => array(
        'id' => (int)$obj->get('id'),
        'name' => (string)$obj->get('name'),
        'description' => (string)$obj->get('description'),
        'resources' => $resources,
    )), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return;
}

// ---- REMOVE ----
if ($action === 'remove') {
    $name = isset($P['name']) ? (string)$P['name'] : '';
    if ($name === '') { throw new Exception('Для action=remove нужен параметр name'); }
    $obj = $modx->getObject('modResourceGroup', array('name' => $name));
    if (!$obj) { throw new Exception('Группа ресурсов не найдена: ' . $name); }
    if ($dry) {
        echo json_encode(array('dry_run' => true, 'action' => 'remove', 'name' => $name, 'id' => (int)$obj->get('id')), JSON_UNESCAPED_UNICODE);
        return;
    }
    if (rg_processor_exists('security/resourcegroup/remove')) {
        rg_run_processor('security/resourcegroup/remove', array('id' => (int)$obj->get('id')));
    } else {
        $obj->remove();
        rg_log_manager('resourcegroup_remove', 'modResourceGroup', (int)$obj->get('id'));
    }
    echo json_encode(array('ok' => true, 'action' => 'removed', 'name' => $name), JSON_UNESCAPED_UNICODE);
    return;
}

// ---- CREATE / UPDATE ----
$name = isset($P['name']) ? (string)$P['name'] : '';
if ($name === '') { throw new Exception('Обязателен параметр name для action: ' . $action); }

$obj = $modx->getObject('modResourceGroup', array('name' => $name));
$isNew = !$obj;
$verb = $isNew ? 'create' : 'update';

$description = isset($P['description']) ? (string)$P['description'] : '';
$resourceIds = rg_list(isset($P['resources']) ? $P['resources'] : null);

if ($dry) {
    echo json_encode(array('dry_run' => true, 'action' => $verb, 'name' => $name, 'description' => $description, 'resources' => $resourceIds), JSON_UNESCAPED_UNICODE);
    return;
}

$data = array('name' => $name, 'description' => $description);
if ($verb === 'update' && $obj) { $data['id'] = (int)$obj->get('id'); }

try {
    $procAction = 'security/resourcegroup/' . $verb;
    if (!$forceDirect && rg_processor_exists($procAction)) {
        rg_run_processor($procAction, $data);
        $via = 'processor';
        // Ресурсы в группе — через процессор security/documentgroup/create
        if ($resourceIds && !$isNew) {
            foreach ($resourceIds as $rid) {
                rg_run_processor('security/documentgroup/create', array(
                    'group' => (int)$obj->get('id'),
                    'document' => (int)$rid,
                ));
            }
        }
    } else {
        if ($isNew) {
            $obj = $modx->newObject('modResourceGroup');
            $obj->set('name', $name);
        }
        $obj->set('description', $description);
        $obj->save();
        // Ресурсы в группе
        if ($resourceIds) {
            $t = $modx->getTableName('modResourceGroupResource');
            foreach ($resourceIds as $rid) {
                $exists = $modx->query("SELECT id FROM {$t} WHERE `group`=" . (int)$obj->get('id') . " AND `document`=" . (int)$rid);
                if (!$exists) {
                    $modx->query("INSERT INTO {$t} (`group`, `document`) VALUES (" . (int)$obj->get('id') . ", " . (int)$rid . ")");
                }
            }
        }
        rg_log_manager($isNew ? 'resourcegroup_create' : 'resourcegroup_update', 'modResourceGroup', (int)$obj->get('id'));
        $via = 'direct';
    }
    echo json_encode(array('ok' => true, 'via' => $via, 'action' => ($isNew ? 'created' : 'updated'), 'name' => $name, 'id' => (int)$obj->get('id'), 'resources_count' => count($resourceIds)), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    echo json_encode(array('ok' => false, 'error' => $e->getMessage()), JSON_UNESCAPED_UNICODE);
}
