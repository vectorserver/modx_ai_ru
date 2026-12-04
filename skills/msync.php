<?php
// Автор: vectorserver
// skills/msync.php — СИНХРОНИЗАЦИЯ miniShop2 Sync (msync)
//
// Компонент msync — импорт/экспорт товаров miniShop2.
// Таблицы: modx_msync_*
// Процессоры: msync/export/*, msync/extend/*, msync/import/*, msync/property/*
//
// ПАРАМЕТРЫ (POST поле "p", JSON):
//   action     : "list" | "export" | "import" | "clean" (default "list")
//   type       : "export" | "import" | "extend" | "property" (default "property")
//   limit, start : пагинация для list (default 20/0)
//   dry_run    : 1 — без выполнения
//
// ЗАПУСК:
//   curl.exe -s -X POST "<API_URL>" -H "X-Api-Token: <TOKEN>" -H "X-Api-User: <API_USER>" `
//     --data-urlencode 'p={"action":"list","type":"property"}'

$P = array();
if (isset($_POST['p'])) {
    $P = json_decode($_POST['p'], true);
    if (!is_array($P)) { throw new Exception('Некорректный JSON в параметре p: ' . json_last_error_msg()); }
}
$action = isset($P['action']) ? (string)$P['action'] : 'list';
$subType = isset($P['type']) ? (string)$P['type'] : 'property';
$dry = !empty($P['dry_run']);

// ---- Утилиты ----
function msync_run_processor($action, $data) {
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

    $className = $subType === 'extend' ? 'msyncExtend' : ($subType === 'property' ? 'msyncProperty' : null);
    if (!$className) { throw new Exception('Неизвестный тип: ' . $subType); }

    $total = $modx->getCount($className);
    $c = $modx->newQuery($className);
    $c->limit($limit, $start);
    $c->sortby('id', 'ASC');
    $items = $c->getCollectionIterator();
    $result = array();
    foreach ($items as $item) { $result[] = $item->toArray(); }

    echo json_encode(array('ok' => true, 'action' => 'list', 'type' => $subType, 'total' => $total, 'count' => count($result), 'items' => $result), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return;
}

// ---- EXPORT ----
if ($action === 'export') {
    if ($dry) {
        $count = $modx->getCount('msProduct');
        echo json_encode(array('dry_run' => true, 'action' => 'export', 'products_count' => $count), JSON_UNESCAPED_UNICODE);
        return;
    }
    // Запуск экспорта
    $resp = msync_run_processor('msync/export/start', array());
    $out = $resp->getResponse();
    echo json_encode(array('ok' => true, 'action' => 'export_started', 'result' => $out), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return;
}

// ---- IMPORT ----
if ($action === 'import') {
    if ($dry) {
        echo json_encode(array('dry_run' => true, 'action' => 'import'), JSON_UNESCAPED_UNICODE);
        return;
    }
    $resp = msync_run_processor('msync/import/start', array());
    $out = $resp->getResponse();
    echo json_encode(array('ok' => true, 'action' => 'import_started', 'result' => $out), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return;
}

// ---- CLEAN ----
if ($action === 'clean') {
    if ($dry) {
        $count = $modx->getCount('msyncProperty') + $modx->getCount('msyncExtend');
        echo json_encode(array('dry_run' => true, 'action' => 'clean', 'count' => $count), JSON_UNESCAPED_UNICODE);
        return;
    }
    $count = $modx->getCount('msyncProperty') + $modx->getCount('msyncExtend');
    $modx->removeCollection('msyncProperty');
    $modx->removeCollection('msyncExtend');
    echo json_encode(array('ok' => true, 'action' => 'cleaned', 'count' => $count), JSON_UNESCAPED_UNICODE);
    return;
}

echo json_encode(array('ok' => false, 'error' => 'Неизвестное действие: ' . $action), JSON_UNESCAPED_UNICODE);
