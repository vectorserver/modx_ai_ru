<?php
// Автор: vectorserver
// skills/msPre.php — ПРЕДЗАКАЗЫ miniShop2 Pre (msPre)
//
// Компонент mspre — предзаказы для miniShop2.
// Таблицы: modx_mspre_* (создаются при установке компонента)
//
// ПАРАМЕТРЫ (POST поле "p", JSON):
//   action     : "list" | "get" | "create" | "update" | "remove" (default "list")
//   id         : ID предзаказа (для get/update/remove)
//   product_id : ID товара
//   customer   : данные покупателя
//   limit, start : пагинация (default 20/0)
//   dry_run    : 1 — без сохранения
//
// ЗАПУСК:
//   curl.exe -s -X POST "<API_URL>" -H "X-Api-Token: <TOKEN>" -H "X-Api-User: <API_USER>" `
//     --data-urlencode 'p={"action":"list"}'

$P = array();
if (isset($_POST['p'])) {
    $P = json_decode($_POST['p'], true);
    if (!is_array($P)) { throw new Exception('Некорректный JSON в параметре p: ' . json_last_error_msg()); }
}
$action = isset($P['action']) ? (string)$P['action'] : 'list';
$dry = !empty($P['dry_run']);

// ---- Утилиты ----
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

// ---- LIST ----
if ($action === 'list') {
    $limit = isset($P['limit']) ? (int)$P['limit'] : 20;
    $start = isset($P['start']) ? (int)$P['start'] : 0;

    $resp = mp_run_processor('mspre/mgr/common/getlist', array('limit' => $limit, 'start' => $start));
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

    $resp = mp_run_processor('mspre/mgr/misc/get', array('id' => $id));
    $out = $resp->getResponse();
    echo json_encode(array('ok' => true, 'action' => 'get', 'item' => $out), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return;
}

// ---- REMOVE ----
if ($action === 'remove') {
    $id = isset($P['id']) ? (int)$P['id'] : 0;
    if ($id === 0) { throw new Exception('Для action=remove нужен параметр id'); }
    if ($dry) {
        echo json_encode(array('dry_run' => true, 'action' => 'remove', 'id' => $id), JSON_UNESCAPED_UNICODE);
        return;
    }
    $resp = mp_run_processor('mspre/mgr/misc/remove', array('id' => $id));
    echo json_encode(array('ok' => true, 'action' => 'removed', 'id' => $id), JSON_UNESCAPED_UNICODE);
    return;
}

// ---- CREATE / UPDATE ----
$product_id = isset($P['product_id']) ? (int)$P['product_id'] : 0;
if ($product_id === 0) { throw new Exception('Обязателен параметр product_id для action: ' . $action); }

$id = isset($P['id']) ? (int)$P['id'] : 0;
$verb = $id ? 'update' : 'create';

if ($dry) {
    echo json_encode(array('dry_run' => true, 'action' => $verb, 'product_id' => $product_id), JSON_UNESCAPED_UNICODE);
    return;
}

$data = array('product_id' => $product_id);
if ($id) { $data['id'] = $id; }

try {
    $procAction = 'mspre/mgr/misc/' . $verb;
    mp_run_processor($procAction, $data);
    echo json_encode(array('ok' => true, 'via' => 'processor', 'action' => ($id ? 'updated' : 'created'), 'id' => $id, 'product_id' => $product_id), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    echo json_encode(array('ok' => false, 'error' => $e->getMessage()), JSON_UNESCAPED_UNICODE);
}
