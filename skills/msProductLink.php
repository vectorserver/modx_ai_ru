<?php
// Автор: vectorserver
// skills/msProductLink.php — СВЯЗИ ТОВАРОВ miniShop2 (msProductLink)
//
// Таблица: modx_ms2_product_links (master, slave, link)
// link — тип связи: one_to_many («С этим товаром покупают»), many_to_many («Похожие товары»)
// Связь с modx_ms2_links (id, name) — справочник типов связей
//
// ПАРАМЕТРЫ (POST поле "p", JSON):
//   action     : "list" | "get" | "create" | "remove" (default "list")
//   id         : ID связи (для get/remove)
//   master     : ID главного товара (обязательно для create)
//   slave      : ID связанного товара (обязательно для create)
//   link       : тип связи (one_to_many, many_to_many)
//   limit, start : пагинация для list (default 20/0)
//   query      : поиск по названию типа или названиям товаров
//   dry_run    : 1 — без сохранения
//
// ЗАПУСК:
//   curl.exe -s -X POST "<API_URL>" -H "X-Api-Token: <TOKEN>" -H "X-Api-User: <API_USER>" `
//     --data-urlencode 'p={"action":"list"}'
//   curl.exe -s -X POST "<API_URL>" -H "X-Api-Token: <TOKEN>" -H "X-Api-User: <API_USER>" `
//     --data-urlencode 'p={"action":"create","master":6,"slave":7,"link":"one_to_many"}'

$P = array();
if (isset($_POST['p'])) {
    $P = json_decode($_POST['p'], true);
    if (!is_array($P)) { throw new Exception('Некорректный JSON в параметре p: ' . json_last_error_msg()); }
}
$action = isset($P['action']) ? (string)$P['action'] : 'list';
$dry = !empty($P['dry_run']);

// ---- Утилиты ----
function pl_run_processor($action, $data) {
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
    $sort = isset($P['sort']) ? (string)$P['sort'] : 'link';
    $dir = isset($P['dir']) ? strtoupper((string)$P['dir']) : 'ASC';
    $query = isset($P['query']) ? (string)$P['query'] : '';
    $master = isset($P['master']) ? (int)$P['master'] : 0;

    $data = array('limit' => $limit, 'start' => $start, 'sort' => $sort, 'dir' => $dir);
    if ($query !== '') { $data['query'] = $query; }
    if ($master > 0) { $data['master'] = $master; }

    $resp = pl_run_processor('minishop2/product/productlink/getlist', $data);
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
    $obj = $modx->getObject('msProductLink', $id);
    if (!$obj) {
        echo json_encode(array('ok' => false, 'error' => 'Связь не найдена: #' . $id), JSON_UNESCAPED_UNICODE);
        return;
    }
    echo json_encode(array('ok' => true, 'action' => 'get', 'item' => array(
        'id' => (int)$obj->get('id'),
        'master' => (int)$obj->get('master'),
        'slave' => (int)$obj->get('slave'),
        'link' => (string)$obj->get('link'),
    )), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return;
}

// ---- REMOVE ----
if ($action === 'remove') {
    $id = isset($P['id']) ? (int)$P['id'] : 0;
    if ($id === 0) { throw new Exception('Для action=remove нужен параметр id'); }
    $obj = $modx->getObject('msProductLink', $id);
    if (!$obj) { throw new Exception('Связь не найдена: #' . $id); }
    if ($dry) {
        echo json_encode(array('dry_run' => true, 'action' => 'remove', 'id' => $id, 'master' => (int)$obj->get('master'), 'slave' => (int)$obj->get('slave')), JSON_UNESCAPED_UNICODE);
        return;
    }
    pl_run_processor('minishop2/product/productlink/remove', array('id' => $id));
    echo json_encode(array('ok' => true, 'action' => 'removed', 'id' => $id, 'master' => (int)$obj->get('master'), 'slave' => (int)$obj->get('slave')), JSON_UNESCAPED_UNICODE);
    return;
}

// ---- CREATE ----
if ($action === 'create') {
    $master = isset($P['master']) ? (int)$P['master'] : 0;
    $slave = isset($P['slave']) ? (int)$P['slave'] : 0;
    $link = isset($P['link']) ? (string)$P['link'] : 'one_to_many';
    if ($master === 0 || $slave === 0) { throw new Exception('Нужны параметры master и slave для action=create'); }
    if ($master === $slave) { throw new Exception('master и slave не могут быть одинаковыми'); }

    if ($dry) {
        echo json_encode(array('dry_run' => true, 'action' => 'create', 'master' => $master, 'slave' => $slave, 'link' => $link), JSON_UNESCAPED_UNICODE);
        return;
    }

    $data = array('master' => $master, 'slave' => $slave, 'link' => $link);
    try {
        pl_run_processor('minishop2/product/productlink/create', $data);
        echo json_encode(array('ok' => true, 'via' => 'processor', 'action' => 'created', 'master' => $master, 'slave' => $slave, 'link' => $link), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    } catch (Throwable $e) {
        echo json_encode(array('ok' => false, 'error' => $e->getMessage()), JSON_UNESCAPED_UNICODE);
    }
    return;
}

echo json_encode(array('ok' => false, 'error' => 'Неизвестное действие: ' . $action), JSON_UNESCAPED_UNICODE);
