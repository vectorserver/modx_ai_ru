<?php
// Автор: vectorserver
// skills/yandexMarketFeed.php — НАСТРОЙКИ ЯНДЕКС.МАРКЕТА (YmField, YmFieldAttribute, YmPricelist, YmCategory)
//
// Таблицы:
//   modx_ym_field — поля фидов (name, title, type, required, etc.)
//   modx_ym_field_attribute — атрибуты полей
//   modx_ym_pricelist — прайс-листы
//   modx_ym_category — категории фидов
//
// ПАРАМЕТРЫ (POST поле "p", JSON):
//   action     : "list" | "get" | "create" | "update" | "remove" (default "list")
//   type       : "field" | "attribute" | "pricelist" | "category" (default "field")
//   id         : ID записи (для get/update/remove)
//   name       : имя/ключ (для CRUD)
//   title      : заголовок (для field)
//   type       : тип поля (для field: text, number, select, etc.)
//   required   : 1/0 (default 0)
//   values     : CSV/JSON значений (для select-полей)
//   limit, start : пагинация (default 20/0)
//   dry_run    : 1 — без сохранения
//
// ЗАПУСК:
//   curl.exe -s -X POST "<API_URL>" -H "X-Api-Token: <TOKEN>" -H "X-Api-User: <API_USER>" `
//     --data-urlencode 'p={"action":"list","type":"field"}'

$P = array();
if (isset($_POST['p'])) {
    $P = json_decode($_POST['p'], true);
    if (!is_array($P)) { throw new Exception('Некорректный JSON в параметре p: ' . json_last_error_msg()); }
}
$action = isset($P['action']) ? (string)$P['action'] : 'list';
$subType = isset($P['type']) ? (string)$P['type'] : 'field';
$dry = !empty($P['dry_run']);

// ---- Утилиты ----
function ym_run_processor($action, $data) {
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
function ym_list($v) {
    if ($v === null || $v === '') { return array(); }
    if (is_array($v)) { return array_values($v); }
    $v = trim((string)$v);
    if ($v === '') { return array(); }
    $j = json_decode($v, true);
    if (is_array($j)) { return array_values($j); }
    return array_map('trim', explode(',', $v));
}

// ---- LIST ----
if ($action === 'list') {
    $limit = isset($P['limit']) ? (int)$P['limit'] : 20;
    $start = isset($P['start']) ? (int)$P['start'] : 0;

    if ($subType === 'field') {
        $resp = ym_run_processor('yandexmarket2/fields/getlist', array('limit' => $limit, 'start' => $start));
    } elseif ($subType === 'pricelist') {
        $resp = ym_run_processor('yandexmarket2/pricelists/getlist', array('limit' => $limit, 'start' => $start));
    } elseif ($subType === 'category') {
        $resp = ym_run_processor('yandexmarket2/categories/getlist', array('limit' => $limit, 'start' => $start));
    } else {
        throw new Exception('Неизвестный тип: ' . $subType);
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

    if ($subType === 'field') {
        $obj = $modx->getObject('YmField', $id);
    } elseif ($subType === 'pricelist') {
        $obj = $modx->getObject('YmPricelist', $id);
    } elseif ($subType === 'category') {
        $obj = $modx->getObject('YmCategory', $id);
    } else {
        throw new Exception('Неизвестный тип: ' . $subType);
    }

    if (!$obj) {
        echo json_encode(array('ok' => false, 'error' => 'Запись не найдена: #' . $id), JSON_UNESCAPED_UNICODE);
        return;
    }
    echo json_encode(array('ok' => true, 'action' => 'get', 'type' => $subType, 'item' => $obj->toArray()), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return;
}

// ---- REMOVE ----
if ($action === 'remove') {
    $id = isset($P['id']) ? (int)$P['id'] : 0;
    if ($id === 0) { throw new Exception('Для action=remove нужен параметр id'); }

    if ($subType === 'field') {
        $obj = $modx->getObject('YmField', $id);
        $procAction = 'yandexmarket2/fields/remove';
    } elseif ($subType === 'pricelist') {
        $obj = $modx->getObject('YmPricelist', $id);
        $procAction = 'yandexmarket2/pricelists/remove';
    } elseif ($subType === 'category') {
        $obj = $modx->getObject('YmCategory', $id);
        $procAction = 'yandexmarket2/categories/remove';
    } else {
        throw new Exception('Неизвестный тип: ' . $subType);
    }

    if (!$obj) { throw new Exception('Запись не найдена: #' . $id); }
    if ($dry) {
        echo json_encode(array('dry_run' => true, 'action' => 'remove', 'type' => $subType, 'id' => $id), JSON_UNESCAPED_UNICODE);
        return;
    }
    ym_run_processor($procAction, array('id' => $id));
    echo json_encode(array('ok' => true, 'action' => 'removed', 'type' => $subType, 'id' => $id), JSON_UNESCAPED_UNICODE);
    return;
}

// ---- CREATE / UPDATE ----
$name = isset($P['name']) ? (string)$P['name'] : '';
if ($name === '') { throw new Exception('Обязателен параметр name для action: ' . $action); }

$id = isset($P['id']) ? (int)$P['id'] : 0;
$obj = $id ? $modx->getObject($subType === 'field' ? 'YmField' : ($subType === 'pricelist' ? 'YmPricelist' : 'YmCategory'), $id) : null;
$isNew = !$obj;
$verb = $isNew ? 'create' : 'update';

$title = isset($P['title']) ? (string)$P['title'] : '';
$type = isset($P['type']) ? (string)$P['type'] : 'text';
$required = isset($P['required']) ? (int)$P['required'] : 0;

if ($dry) {
    echo json_encode(array('dry_run' => true, 'action' => $verb, 'type' => $subType, 'name' => $name, 'title' => $title), JSON_UNESCAPED_UNICODE);
    return;
}

$data = array('name' => $name, 'title' => $title, 'type' => $type, 'required' => $required);
if ($verb === 'update' && $obj) { $data['id'] = $id; }

try {
    $procAction = 'yandexmarket2/' . $subType . 's/' . $verb;
    ym_run_processor($procAction, $data);
    echo json_encode(array('ok' => true, 'via' => 'processor', 'action' => ($isNew ? 'created' : 'updated'), 'type' => $subType, 'id' => (int)$obj->get('id'), 'name' => $name), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    echo json_encode(array('ok' => false, 'error' => $e->getMessage()), JSON_UNESCAPED_UNICODE);
}
