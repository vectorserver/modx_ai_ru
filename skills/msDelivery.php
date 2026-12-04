<?php
// Автор: vectorserver
// skills/msDelivery.php — CRUD ДОСТАВОК miniShop2 (msDelivery)
//
// Таблица: modx_ms2_deliveries (name, description, class, price, distance_price, weight_price,
//   free_delivery_amount, active, rank)
// Связи: modx_ms2_delivery_payments (delivery_id <-> payment_id)
//
// ПРАВИЛО ПРОЕКТА:
//   1) Основной путь — штатные процессоры ms2 settings/delivery/*
//   2) Резервный путь — прямой xPDO API + logManagerAction.
//
// ПАРАМЕТРЫ (POST поле "p", JSON):
//   action     : "list" | "get" | "create" | "update" | "remove" (default "list")
//   id         : ID доставки (для get/update/remove)
//   name       : название (обязательно для CRUD)
//   description: описание (необяз.)
//   class      : класс обработчика (default msDeliveryDefault)
//   price      : цена (default 0)
//   distance_price: цена за км (default 0)
//   weight_price: цена за кг (default 0)
//   free_delivery_amount: сумма бесплатной доставки (default 0)
//   active     : 1/0 (default 1)
//   rank       : порядок сортировки (default 0)
//   payments   : CSV или JSON массив ID платежей (для create/update)
//   limit, start : пагинация для list (default 20/0)
//   dry_run    : 1 — без сохранения
//
// ЗАПУСК:
//   curl.exe -s -X POST "<API_URL>" -H "X-Api-Token: <TOKEN>" -H "X-Api-User: <API_USER>" `
//     --data-urlencode 'p={"action":"list"}'
//   curl.exe -s -X POST "<API_URL>" -H "X-Api-Token: <TOKEN>" -H "X-Api-User: <API_USER>" `
//     --data-urlencode 'p={"action":"create","name":"Почта","price":450}'

$P = array();
if (isset($_POST['p'])) {
    $P = json_decode($_POST['p'], true);
    if (!is_array($P)) { throw new Exception('Некорректный JSON в параметре p: ' . json_last_error_msg()); }
}
$action = isset($P['action']) ? (string)$P['action'] : 'list';
$dry = !empty($P['dry_run']);

// ---- Утилиты ----
function ms_processor_exists($action) {
    $base = MODX_CORE_PATH . 'model/modx/processors/';
    $action = ltrim($action, '/');
    return is_file($base . $action . '.class.php') || is_file($base . $action . '.php');
}
function ms_run_processor($action, $data) {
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
function ms_log_manager($act, $classKey, $id) {
    global $modx;
    $uid = ($modx->user && $modx->user->get('id')) ? (int)$modx->user->get('id') : null;
    $modx->logManagerAction($act, $classKey, (int)$id, $uid);
}
function ms_list($v) {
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

    $resp = ms_run_processor('minishop2/settings/delivery/getlist', $data);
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
    $obj = $modx->getObject('msDelivery', $id);
    if (!$obj) {
        echo json_encode(array('ok' => false, 'error' => 'Доставка не найдена: #' . $id), JSON_UNESCAPED_UNICODE);
        return;
    }
    // Получаем связанные платежи
    $t = $modx->getTableName('msDeliveryMember');
    $payments = sk_rows("SELECT payment_id FROM {$t} WHERE delivery_id=" . $id);
    $paymentIds = array_map(function($r) { return (int)$r['payment_id']; }, $payments);

    echo json_encode(array('ok' => true, 'action' => 'get', 'item' => array(
        'id' => (int)$obj->get('id'),
        'name' => (string)$obj->get('name'),
        'description' => (string)$obj->get('description'),
        'class' => (string)$obj->get('class_key'),
        'price' => (float)$obj->get('price'),
        'distance_price' => (float)$obj->get('distance_price'),
        'weight_price' => (float)$obj->get('weight_price'),
        'free_delivery_amount' => (float)$obj->get('free_delivery_amount'),
        'active' => (int)$obj->get('active'),
        'rank' => (int)$obj->get('rank'),
        'payments' => $paymentIds,
    )), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return;
}

// ---- REMOVE ----
if ($action === 'remove') {
    $id = isset($P['id']) ? (int)$P['id'] : 0;
    if ($id === 0) { throw new Exception('Для action=remove нужен параметр id'); }
    $obj = $modx->getObject('msDelivery', $id);
    if (!$obj) { throw new Exception('Доставка не найдена: #' . $id); }
    if ($dry) {
        echo json_encode(array('dry_run' => true, 'action' => 'remove', 'id' => $id, 'name' => (string)$obj->get('name')), JSON_UNESCAPED_UNICODE);
        return;
    }
    ms_run_processor('minishop2/settings/delivery/remove', array('id' => $id));
    echo json_encode(array('ok' => true, 'action' => 'removed', 'id' => $id, 'name' => (string)$obj->get('name')), JSON_UNESCAPED_UNICODE);
    return;
}

// ---- CREATE / UPDATE ----
$name = isset($P['name']) ? (string)$P['name'] : '';
if ($name === '') { throw new Exception('Обязателен параметр name для action: ' . $action); }

$id = isset($P['id']) ? (int)$P['id'] : 0;
$obj = $id ? $modx->getObject('msDelivery', $id) : null;
$isNew = !$obj;
$verb = $isNew ? 'create' : 'update';

$description = isset($P['description']) ? (string)$P['description'] : '';
$class = isset($P['class']) ? (string)$P['class'] : 'msDeliveryDefault';
$price = isset($P['price']) ? (float)$P['price'] : 0;
$distancePrice = isset($P['distance_price']) ? (float)$P['distance_price'] : 0;
$weightPrice = isset($P['weight_price']) ? (float)$P['weight_price'] : 0;
$freeDeliveryAmount = isset($P['free_delivery_amount']) ? (float)$P['free_delivery_amount'] : 0;
$active = isset($P['active']) ? (int)$P['active'] : 1;
$rank = isset($P['rank']) ? (int)$P['rank'] : 0;
$paymentIds = ms_list(isset($P['payments']) ? $P['payments'] : null);

if ($dry) {
    echo json_encode(array('dry_run' => true, 'action' => $verb, 'name' => $name, 'price' => $price, 'payments' => $paymentIds), JSON_UNESCAPED_UNICODE);
    return;
}

$data = array(
    'name' => $name, 'description' => $description, 'class_key' => $class,
    'price' => $price, 'distance_price' => $distancePrice, 'weight_price' => $weightPrice,
    'free_delivery_amount' => $freeDeliveryAmount, 'active' => $active, 'rank' => $rank,
);
if ($verb === 'update' && $obj) { $data['id'] = $id; }

try {
    $procAction = 'minishop2/settings/delivery/' . $verb;
    ms_run_processor($procAction, $data);
    // Связи с платежами
    if ($paymentIds) {
        foreach ($paymentIds as $pid) {
            $t = $modx->getTableName('msDeliveryMember');
            $exists = $modx->query("SELECT id FROM {$t} WHERE delivery_id=" . ($isNew ? (int)$obj->get('id') : $id) . " AND payment_id=" . (int)$pid);
            if (!$exists) {
                $modx->query("INSERT INTO {$t} (delivery_id, payment_id) VALUES (" . ($isNew ? (int)$obj->get('id') : $id) . ", " . (int)$pid . ")");
            }
        }
    }
    echo json_encode(array('ok' => true, 'via' => 'processor', 'action' => ($isNew ? 'created' : 'updated'), 'id' => (int)$obj->get('id'), 'name' => $name), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    echo json_encode(array('ok' => false, 'error' => $e->getMessage()), JSON_UNESCAPED_UNICODE);
}
