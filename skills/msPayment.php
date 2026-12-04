<?php
// Автор: vectorserver
// skills/msPayment.php — CRUD ПЛАТЕЖЕЙ miniShop2 (msPayment)
//
// Таблица: modx_ms2_payments (name, description, class, price, active, rank)
// Связи: modx_ms2_payment_deliveries (payment_id <-> delivery_id)
//
// ПАРАМЕТРЫ (POST поле "p", JSON):
//   action     : "list" | "get" | "create" | "update" | "remove" (default "list")
//   id         : ID платежа (для get/update/remove)
//   name       : название (обязательно для CRUD)
//   description: описание (необяз.)
//   class      : класс обработчика (default msPaymentHandler)
//   price      : цена/комиссия (default 0)
//   active     : 1/0 (default 1)
//   rank       : порядок сортировки (default 0)
//   deliveries : CSV или JSON массив ID доставок (для create/update)
//   limit, start : пагинация для list (default 20/0)
//   dry_run    : 1 — без сохранения
//
// ЗАПУСК:
//   curl.exe -s -X POST "<API_URL>" -H "X-Api-Token: <TOKEN>" -H "X-Api-User: <API_USER>" `
//     --data-urlencode 'p={"action":"list"}'
//   curl.exe -s -X POST "<API_URL>" -H "X-Api-Token: <TOKEN>" -H "X-Api-User: <API_USER>" `
//     --data-urlencode 'p={"action":"create","name":"Наличные","price":0}'

$P = array();
if (isset($_POST['p'])) {
    $P = json_decode($_POST['p'], true);
    if (!is_array($P)) { throw new Exception('Некорректный JSON в параметре p: ' . json_last_error_msg()); }
}
$action = isset($P['action']) ? (string)$P['action'] : 'list';
$dry = !empty($P['dry_run']);

// ---- Утилиты ----
function mp_processor_exists($action) {
    $base = MODX_CORE_PATH . 'model/modx/processors/';
    $action = ltrim($action, '/');
    return is_file($base . $action . '.class.php') || is_file($base . $action . '.php');
}
function mp_run_processor($action, $data) {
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
function mp_list($v) {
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
    $sort = isset($P['sort']) ? (string)$P['sort'] : 'rank';
    $dir = isset($P['dir']) ? strtoupper((string)$P['dir']) : 'ASC';
    $query = isset($P['query']) ? (string)$P['query'] : '';

    $data = array('limit' => $limit, 'start' => $start, 'sort' => $sort, 'dir' => $dir, 'combo' => false);
    if ($query !== '') { $data['query'] = $query; }

    $resp = mp_run_processor('minishop2/settings/payment/getlist', $data);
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
    $obj = $modx->getObject('msPayment', $id);
    if (!$obj) {
        echo json_encode(array('ok' => false, 'error' => 'Платёж не найден: #' . $id), JSON_UNESCAPED_UNICODE);
        return;
    }
    // Связанные доставки
    $t = $modx->getTableName('msPaymentMember');
    $deliveries = sk_rows("SELECT delivery_id FROM {$t} WHERE payment_id=" . $id);
    $deliveryIds = array_map(function($r) { return (int)$r['delivery_id']; }, $deliveries);

    echo json_encode(array('ok' => true, 'action' => 'get', 'item' => array(
        'id' => (int)$obj->get('id'),
        'name' => (string)$obj->get('name'),
        'description' => (string)$obj->get('description'),
        'class' => (string)$obj->get('class_key'),
        'price' => (float)$obj->get('price'),
        'active' => (int)$obj->get('active'),
        'rank' => (int)$obj->get('rank'),
        'deliveries' => $deliveryIds,
    )), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return;
}

// ---- REMOVE ----
if ($action === 'remove') {
    $id = isset($P['id']) ? (int)$P['id'] : 0;
    if ($id === 0) { throw new Exception('Для action=remove нужен параметр id'); }
    $obj = $modx->getObject('msPayment', $id);
    if (!$obj) { throw new Exception('Платёж не найден: #' . $id); }
    if ($dry) {
        echo json_encode(array('dry_run' => true, 'action' => 'remove', 'id' => $id, 'name' => (string)$obj->get('name')), JSON_UNESCAPED_UNICODE);
        return;
    }
    mp_run_processor('minishop2/settings/payment/remove', array('id' => $id));
    echo json_encode(array('ok' => true, 'action' => 'removed', 'id' => $id, 'name' => (string)$obj->get('name')), JSON_UNESCAPED_UNICODE);
    return;
}

// ---- CREATE / UPDATE ----
$name = isset($P['name']) ? (string)$P['name'] : '';
if ($name === '') { throw new Exception('Обязателен параметр name для action: ' . $action); }

$id = isset($P['id']) ? (int)$P['id'] : 0;
$obj = $id ? $modx->getObject('msPayment', $id) : null;
$isNew = !$obj;
$verb = $isNew ? 'create' : 'update';

$description = isset($P['description']) ? (string)$P['description'] : '';
$class = isset($P['class']) ? (string)$P['class'] : 'msPaymentHandler';
$price = isset($P['price']) ? (float)$P['price'] : 0;
$active = isset($P['active']) ? (int)$P['active'] : 1;
$rank = isset($P['rank']) ? (int)$P['rank'] : 0;
$deliveryIds = mp_list(isset($P['deliveries']) ? $P['deliveries'] : null);

if ($dry) {
    echo json_encode(array('dry_run' => true, 'action' => $verb, 'name' => $name, 'price' => $price, 'deliveries' => $deliveryIds), JSON_UNESCAPED_UNICODE);
    return;
}

$data = array('name' => $name, 'description' => $description, 'class_key' => $class, 'price' => $price, 'active' => $active, 'rank' => $rank);
if ($verb === 'update' && $obj) { $data['id'] = $id; }

try {
    $procAction = 'minishop2/settings/payment/' . $verb;
    mp_run_processor($procAction, $data);
    // Связи с доставками
    if ($deliveryIds) {
        $ownerId = $isNew ? (int)$obj->get('id') : $id;
        $t = $modx->getTableName('msPaymentMember');
        foreach ($deliveryIds as $did) {
            $exists = $modx->query("SELECT id FROM {$t} WHERE payment_id=" . $ownerId . " AND delivery_id=" . (int)$did);
            if (!$exists) {
                $modx->query("INSERT INTO {$t} (payment_id, delivery_id) VALUES (" . $ownerId . ", " . (int)$did . ")");
            }
        }
    }
    echo json_encode(array('ok' => true, 'via' => 'processor', 'action' => ($isNew ? 'created' : 'updated'), 'id' => (int)$obj->get('id'), 'name' => $name), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    echo json_encode(array('ok' => false, 'error' => $e->getMessage()), JSON_UNESCAPED_UNICODE);
}
