<?php
// Автор: vectorserver
// skills/msOption.php — CRUD ОПЦИЙ miniShop2 (msOption)
//
// Таблица: modx_ms2_options (key, caption, type, data)
// Связи: modx_ms2_category_options (category_id <-> option_id)
// Типы опций: text, textarea, number, price, float, date, datetime, select, multiselect, checkbox, radiobox
//
// ПАРАМЕТРЫ (POST поле "p", JSON):
//   action     : "list" | "get" | "create" | "update" | "remove" (default "list")
//   id         : ID опции (для get/update/remove)
//   key        : ключ опции (обязательно для CRUD, уникален)
//   caption    : подпись
//   type       : тип (text, textarea, number, price, float, date, datetime, select, multiselect, checkbox, radiobox)
//   data       : JSON-строка данных (параметры типа, placeholder и т.д.)
//   categories : CSV/JSON массив ID категорий (для create/update)
//   limit, start : пагинация для list (default 20/0)
//   dry_run    : 1 — без сохранения
//
// ЗАПУСК:
//   curl.exe -s -X POST "<API_URL>" -H "X-Api-Token: <TOKEN>" -H "X-Api-User: <API_USER>" `
//     --data-urlencode 'p={"action":"list"}'
//   curl.exe -s -X POST "<API_URL>" -H "X-Api-Token: <TOKEN>" -H "X-Api-User: <API_USER>" `
//     --data-urlencode 'p={"action":"create","key":"material","caption":"Материал","type":"text"}'

$P = array();
if (isset($_POST['p'])) {
    $P = json_decode($_POST['p'], true);
    if (!is_array($P)) { throw new Exception('Некорректный JSON в параметре p: ' . json_last_error_msg()); }
}
$action = isset($P['action']) ? (string)$P['action'] : 'list';
$dry = !empty($P['dry_run']);

// ---- Утилиты ----
function mo_processor_exists($action) {
    $base = MODX_CORE_PATH . 'model/modx/processors/';
    $action = ltrim($action, '/');
    return is_file($base . $action . '.class.php') || is_file($base . $action . '.php');
}
function mo_run_processor($action, $data) {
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
function mo_list($v) {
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
    $sort = isset($P['sort']) ? (string)$P['sort'] : 'key';
    $dir = isset($P['dir']) ? strtoupper((string)$P['dir']) : 'ASC';
    $query = isset($P['query']) ? (string)$P['query'] : '';
    $category = isset($P['category']) ? (int)$P['category'] : 0;

    $data = array('limit' => $limit, 'start' => $start, 'sort' => $sort, 'dir' => $dir);
    if ($query !== '') { $data['query'] = $query; }
    if ($category > 0) { $data['category'] = $category; }

    $resp = mo_run_processor('minishop2/settings/option/getlist', $data);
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
    $obj = $modx->getObject('msOption', $id);
    if (!$obj) {
        echo json_encode(array('ok' => false, 'error' => 'Опция не найдена: #' . $id), JSON_UNESCAPED_UNICODE);
        return;
    }
    // Категории
    $t = $modx->getTableName('msCategoryOption');
    $cats = sk_rows("SELECT category_id FROM {$t} WHERE option_id=" . $id);
    $catIds = array_map(function($r) { return (int)$r['category_id']; }, $cats);
    $data = $obj->get('data');
    if (is_string($data)) { $data = json_decode($data, true); }

    echo json_encode(array('ok' => true, 'action' => 'get', 'item' => array(
        'id' => (int)$obj->get('id'),
        'key' => (string)$obj->get('key'),
        'caption' => (string)$obj->get('caption'),
        'type' => (string)$obj->get('type'),
        'data' => $data,
        'categories' => $catIds,
    )), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return;
}

// ---- REMOVE ----
if ($action === 'remove') {
    $id = isset($P['id']) ? (int)$P['id'] : 0;
    if ($id === 0) { throw new Exception('Для action=remove нужен параметр id'); }
    $obj = $modx->getObject('msOption', $id);
    if (!$obj) { throw new Exception('Опция не найдена: #' . $id); }
    if ($dry) {
        echo json_encode(array('dry_run' => true, 'action' => 'remove', 'id' => $id, 'key' => (string)$obj->get('key')), JSON_UNESCAPED_UNICODE);
        return;
    }
    mo_run_processor('minishop2/settings/option/remove', array('id' => $id));
    echo json_encode(array('ok' => true, 'action' => 'removed', 'id' => $id, 'key' => (string)$obj->get('key')), JSON_UNESCAPED_UNICODE);
    return;
}

// ---- CREATE / UPDATE ----
$key = isset($P['key']) ? (string)$P['key'] : '';
if ($key === '') { throw new Exception('Обязателен параметр key для action: ' . $action); }
$key = str_replace('.', '_', $key);

$id = isset($P['id']) ? (int)$P['id'] : 0;
$obj = $id ? $modx->getObject('msOption', $id) : null;
$isNew = !$obj;
$verb = $isNew ? 'create' : 'update';

$caption = isset($P['caption']) ? (string)$P['caption'] : $key;
$type = isset($P['type']) ? (string)$P['type'] : 'text';
$data = isset($P['data']) ? (is_array($P['data']) ? json_encode($P['data'], JSON_UNESCAPED_UNICODE) : (string)$P['data']) : '';
$categories = mo_list(isset($P['categories']) ? $P['categories'] : null);

if ($dry) {
    echo json_encode(array('dry_run' => true, 'action' => $verb, 'key' => $key, 'caption' => $caption, 'type' => $type, 'categories' => $categories), JSON_UNESCAPED_UNICODE);
    return;
}

$data = array('key' => $key, 'caption' => $caption, 'type' => $type, 'data' => $data);
if ($verb === 'update' && $obj) { $data['id'] = $id; }

try {
    $procAction = 'minishop2/settings/option/' . $verb;
    mo_run_processor($procAction, $data);
    // Категории
    if ($categories) {
        $ownerId = $isNew ? (int)$obj->get('id') : $id;
        $t = $modx->getTableName('msCategoryOption');
        foreach ($categories as $cid) {
            $exists = $modx->query("SELECT id FROM {$t} WHERE option_id=" . $ownerId . " AND category_id=" . (int)$cid);
            if (!$exists) {
                $modx->query("INSERT INTO {$t} (option_id, category_id) VALUES (" . $ownerId . ", " . (int)$cid . ")");
            }
        }
    }
    echo json_encode(array('ok' => true, 'via' => 'processor', 'action' => ($isNew ? 'created' : 'updated'), 'id' => (int)$obj->get('id'), 'key' => $key), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    echo json_encode(array('ok' => false, 'error' => $e->getMessage()), JSON_UNESCAPED_UNICODE);
}
