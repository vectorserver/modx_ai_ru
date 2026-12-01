<?php
// Автор: vectorserver
// skills/create_order.php — создание/дополнение тестового заказа miniShop2
// через штатные процессоры (orders/create, orders/update, orders/product/create).
//
// ПАРАМЕТРЫ (JSON в поле p):
//   items    = [{"id":336,"count":2,"price":1500,"name":"...","weight":100}, ...]
//   delivery = 1, payment = 1, status = 1 (Новый)
//   comment  = "текст комментария"
//   order_id = ID существующего заказа (тогда новые позиции добавляются к нему)
//   address  = {"receiver":"...","phone":"...","email":"...","country":"...",
//               "index":"...","region":"...","city":"...","street":"...",
//               "building":"...","room":"...","text_address":"...","comment":"..."}
//   dry_run  = 1
//
// Пример (PowerShell 5.1):
//   '{"items":[{"id":336,"count":2},{"id":337,"count":1}],
//     "address":{"receiver":"Иван Тестов","phone":"+7 900 000-00-00","email":"test@example.com"}}'
//   | curl.exe -s -X POST $API_URL -H "X-Api-Token: $T" -H "X-Api-User: $U" `
//       --data-urlencode "code@skills/create_order.php" --data-urlencode "p@-" -o request.json
//
// ВАЖНО: miniShop2-процессоры заказов наследуют modObjectCreateProcessor /
// modObjectUpdateProcessor, поэтому перед вызовом нужен modprocessor.class.php.
// Класс процессора берётся из return-строки файла: $modx->runProcessor() ломается
// на include_once, если класс уже подгружен (та же проблема, что у товаров).
//
// СХЕМА БД: на этом сайте таблица modx_ms2_order_addresses — СТАРАЯ (без order_id,
// связь через modx_ms2_orders.address). Навык определяет схему автоматически и
// пишет адрес совместимым способом.

function sk_p() {
    $P = array();
    if (isset($_POST['p']) && trim((string)$_POST['p']) !== '') {
        $j = json_decode($_POST['p'], true);
        if (!is_array($j)) { throw new Exception('Некорректный JSON в поле p: ' . json_last_error_msg()); }
        $P = $j;
    }
    foreach ($_POST as $k => $v) {
        if ($k === 'code' || $k === 'token' || $k === 'p') { continue; }
        $P[$k] = $v;
    }
    return $P;
}
function sk_out($data) { echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); }
function sk_int($v, $def = 0) { return ($v === null || $v === '') ? $def : (int)$v; }
function sk_num($v, $def = 0) { return ($v === null || $v === '') ? $def : (float)$v; }

function sk_ms_core() {
    global $modx;
    return $modx->getOption('minishop2.core_path', null, $modx->getOption('core_path') . 'components/minishop2/');
}
function sk_ms_processor($action, $data) {
    global $modx;
    $file = sk_ms_core() . 'processors/mgr/' . $action . '.class.php';
    if (!is_file($file)) { throw new Exception('Процессор miniShop2 не найден: ' . $action); }
    $src = file_get_contents($file);
    if (!preg_match("/return\s+['\"]([A-Za-z0-9_]+)['\"]\s*;/", $src, $m)) {
        throw new Exception('Не удалось определить класс процессора в ' . $file);
    }
    $className = $m[1];
    if (!class_exists($className)) { require_once $file; }
    if (!class_exists($className)) { throw new Exception('Класс процессора не найден: ' . $className); }
    $processor = call_user_func_array(array($className, 'getInstance'), array(&$modx, $className, $data));
    $processor->setPath($file);
    return $processor->run();
}
function sk_ms_errors($response) {
    $msgs = array();
    if (!$response) { return array('процессор не вернул ответ'); }
    if ($response->getMessage() !== '') { $msgs[] = $response->getMessage(); }
    foreach ((array)$response->getFieldErrors() as $fe) {
        $field = is_object($fe) ? (isset($fe->field) ? $fe->field : '') : (isset($fe['field']) ? $fe['field'] : '');
        $message = is_object($fe) ? (isset($fe->message) ? $fe->message : '') : (isset($fe['message']) ? $fe['message'] : '');
        if ($message !== '') { $msgs[] = ($field !== '' ? $field . ': ' : '') . $message; }
    }
    return $msgs;
}
function sk_ms_check($response, $action) {
    if (!$response || $response->isError()) {
        throw new Exception($action . ' завершился ошибкой: ' . implode('; ', sk_ms_errors($response)));
    }
    return $response->getObject();
}
function sk_db_has_column($table, $column) {
    global $modx;
    $st = $modx->query("SHOW COLUMNS FROM `" . $table . "` LIKE '" . str_replace("'", "''", $column) . "'");
    return $st && $st->fetch(PDO::FETCH_ASSOC);
}
function sk_order_address($order, array $addr) {
    global $modx;
    if (!$addr) { return null; }
    $orderId = (int)$order->get('id');
    $newSchema = (bool)sk_db_has_column('modx_ms2_order_addresses', 'order_id');

    if ($newSchema) {
        $object = $modx->getObject('msOrderAddress', array('order_id' => $orderId), false);
        if (!$object) {
            $object = $modx->newObject('msOrderAddress');
            $object->set('order_id', $orderId);
            $object->set('user_id', (int)$order->get('user_id'));
            $object->set('createdon', time());
        }
        foreach ($addr as $k => $v) { $object->set($k, $v); }
        if (!$object->save()) { throw new Exception('Не удалось сохранить адрес заказа'); }
        return (int)$object->get('id');
    }

    // Старая схема: modx_ms2_order_addresses без order_id, связь orders.address.
    $fields = array('user_id', 'receiver', 'phone', 'email', 'country', 'index', 'region', 'city', 'metro',
        'street', 'building', 'entrance', 'floor', 'room', 'comment', 'text_address', 'properties');
    $addressId = 0;
    $st = $modx->query("SELECT `address` FROM `modx_ms2_orders` WHERE `id` = " . $orderId);
    if ($st) { $row = $st->fetch(PDO::FETCH_ASSOC); $addressId = $row ? (int)$row['address'] : 0; }
    $data = array('updatedon' => date('Y-m-d H:i:s'));
    foreach ($fields as $k) { if (array_key_exists($k, $addr)) { $data[$k] = $addr[$k]; } }
    if (isset($addr['properties']) && is_array($addr['properties'])) {
        $data['properties'] = json_encode($addr['properties'], JSON_UNESCAPED_UNICODE);
    }

    if ($addressId) {
        $set = array(); $args = array();
        foreach ($data as $k => $v) { $set[] = "`" . $k . "` = ?"; $args[] = $v; }
        $args[] = $addressId;
        $stmt = $modx->prepare("UPDATE `modx_ms2_order_addresses` SET " . implode(', ', $set) . " WHERE `id` = ?");
        if (!$stmt->execute($args)) { throw new Exception('Не удалось обновить адрес заказа'); }
    } else {
        $data['user_id'] = (int)$order->get('user_id');
        $data['createdon'] = date('Y-m-d H:i:s');
        $cols = array_keys($data); $args = array_values($data);
        $stmt = $modx->prepare("INSERT INTO `modx_ms2_order_addresses` (`" . implode('`,`', $cols) . "`) VALUES (" . implode(',', array_fill(0, count($cols), '?')) . ")");
        if (!$stmt->execute($args)) { throw new Exception('Не удалось создать адрес заказа: ' . print_r($stmt->errorInfo(), true)); }
        $addressId = (int)$modx->lastInsertId();
        $stmt = $modx->prepare("UPDATE `modx_ms2_orders` SET `address` = ?, `updatedon` = NOW() WHERE `id` = ?");
        $stmt->execute(array($addressId, $orderId));
    }
    $userId = ($modx->user && $modx->user->get('id')) ? (int)$modx->user->get('id') : null;
    $modx->logManagerAction('msorder_update', 'msOrder', $orderId, $userId);
    return $addressId;
}

try {
    $P = sk_p();
    $items = isset($P['items']) ? $P['items'] : array();
    if (is_string($items)) {
        $items = json_decode($items, true);
        if (!is_array($items)) { throw new Exception('items должен быть JSON-массивом'); }
    }
    if (!$items) { throw new Exception('Передайте хотя бы одну позицию в items'); }

    $dryRun = !empty($P['dry_run']);
    $delivery = sk_int(isset($P['delivery']) ? $P['delivery'] : 1, 1);
    $payment = sk_int(isset($P['payment']) ? $P['payment'] : 1, 1);
    $status = sk_int(isset($P['status']) ? $P['status'] : 1, 1);
    $comment = isset($P['comment']) ? (string)$P['comment'] : (isset($P['order_comment']) ? (string)$P['order_comment'] : '');
    $orderId = sk_int(isset($P['order_id']) ? $P['order_id'] : 0);
    $address = isset($P['address']) ? $P['address'] : array();
    if (is_string($address)) { $address = json_decode($address, true) ?: array(); }
    if (isset($P['addr_receiver'])) {
        foreach ($P as $k => $v) { if (strpos($k, 'addr_') === 0) { $address[substr($k, 5)] = $v; } }
    }

    $modx->getService('miniShop2');
    require_once MODX_CORE_PATH . 'model/modx/modprocessor.class.php';
    $newAddressSchema = (bool)sk_db_has_column('modx_ms2_order_addresses', 'order_id');

    if ($dryRun) {
        sk_out(array('ok' => true, 'dry_run' => true, 'order_id' => $orderId, 'items' => $items, 'address' => $address, 'delivery' => $delivery, 'payment' => $payment, 'status' => $status));
        exit;
    }

    if (!$orderId) {
        $r = sk_ms_processor('orders/create', array(
            'context' => 'web',
            'order_comment' => $comment,
        ));
        $created = sk_ms_check($r, 'orders/create');
        $orderId = is_array($created) && isset($created['id']) ? (int)$created['id'] : 0;
        if (!$orderId) { throw new Exception('orders/create не вернул ID заказа'); }
    }

    $order = $modx->getObject('msOrder', $orderId, false);
    if (!$order) { throw new Exception('Заказ не найден: ' . $orderId); }

    $update = array(
        'id' => $orderId,
        'status' => $status,
        'delivery' => $delivery,
        'payment' => $payment,
    );
    if ($comment !== '') { $update['order_comment'] = $comment; }
    // В старой схеме процессор не сможет сохранить addr_*: пишем адрес отдельно.
    if ($newAddressSchema) {
        foreach ($address as $k => $v) { $update['addr_' . $k] = $v; }
    }
    $r = sk_ms_processor('orders/update', $update);
    sk_ms_check($r, 'orders/update');

    $order = $modx->getObject('msOrder', $orderId, false);
    $addressId = sk_order_address($order, $address);

    $existingProducts = array();
    foreach ($modx->getCollection('msOrderProduct', array('order_id' => $orderId)) as $op) {
        $existingProducts[(int)$op->get('product_id')] = (int)$op->get('id');
    }

    $added = array();
    foreach ($items as $it) {
        $productId = sk_int(isset($it['id']) ? $it['id'] : (isset($it['product_id']) ? $it['product_id'] : 0));
        if (!$productId) { throw new Exception('У позиции не указан id товара'); }
        $count = sk_int(isset($it['count']) ? $it['count'] : 1, 1);
        $product = $modx->getObject('msProduct', $productId, false);
        if (!$product) { throw new Exception('Товар не найден: ' . $productId); }
        $pdata = $modx->getObject('msProductData', $productId, false);
        $price = sk_num(isset($it['price']) ? $it['price'] : ($pdata ? $pdata->get('price') : 0));
        $name = isset($it['name']) ? $it['name'] : $product->get('pagetitle');
        $weight = sk_num(isset($it['weight']) ? $it['weight'] : ($pdata ? $pdata->get('weight') : 0));
        $options = isset($it['options']) ? $it['options'] : array();
        if (is_string($options)) { $options = json_decode($options, true) ?: array(); }

        if (isset($existingProducts[$productId]) && empty($P['add_duplicates'])) {
            $added[] = array('product_id' => $productId, 'skipped' => 'already_in_order', 'order_product_id' => $existingProducts[$productId]);
            continue;
        }

        $r = sk_ms_processor('orders/product/create', array(
            'order_id' => $orderId,
            'id' => $productId,
            'count' => $count,
            'price' => $price,
            'name' => $name,
            'weight' => $weight,
            'options' => json_encode($options, JSON_UNESCAPED_UNICODE),
        ));
        $saved = sk_ms_check($r, 'orders/product/create');
        $added[] = array(
            'order_product_id' => is_array($saved) && isset($saved['id']) ? (int)$saved['id'] : 0,
            'product_id' => $productId,
            'name' => $name,
            'count' => $count,
            'price' => $price,
            'cost' => $price * $count,
        );
    }

    $order = $modx->getObject('msOrder', $orderId, false);
    $order->updateProducts();
    $order = $modx->getObject('msOrder', $orderId, false);
    $statusObj = $modx->getObject('msOrderStatus', (int)$order->get('status'));
    $deliveryObj = $modx->getObject('msDelivery', (int)$order->get('delivery'));
    $paymentObj = $modx->getObject('msPayment', (int)$order->get('payment'));
    $products = array();
    foreach ($modx->getCollection('msOrderProduct', array('order_id' => $orderId)) as $op) {
        $products[] = array(
            'id' => (int)$op->get('id'), 'product_id' => (int)$op->get('product_id'),
            'name' => $op->get('name'), 'count' => (int)$op->get('count'),
            'price' => (float)$op->get('price'), 'weight' => (float)$op->get('weight'), 'cost' => (float)$op->get('cost'),
        );
    }

    $modx->cacheManager->refresh(array('auto_assign' => array()));
    sk_out(array('ok' => true, 'order' => array(
        'id' => (int)$order->get('id'),
        'num' => $order->get('num'),
        'status_id' => (int)$order->get('status'),
        'status' => $statusObj ? $statusObj->get('name') : null,
        'delivery' => $deliveryObj ? $deliveryObj->get('name') : null,
        'payment' => $paymentObj ? $paymentObj->get('name') : null,
        'cart_cost' => (float)$order->get('cart_cost'),
        'delivery_cost' => (float)$order->get('delivery_cost'),
        'cost' => (float)$order->get('cost'),
        'weight' => (float)$order->get('weight'),
        'createdon' => $order->get('createdon'),
        'order_comment' => $order->get('order_comment'),
        'user_id' => (int)$order->get('user_id'),
        'address_id' => $addressId,
    ), 'added' => $added, 'products' => $products));
} catch (Throwable $e) {
    sk_out(array('ok' => false, 'error' => $e->getMessage()));
}
