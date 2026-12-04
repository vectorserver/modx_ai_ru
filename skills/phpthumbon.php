<?php
// Автор: vectorserver
// skills/phpthumbon.php — ПРЕВЬЮШКИ phpThumbOn (ThumbImages)
//
// Таблица: modx_thumbimages (hash, image, time, width, height, quality)
// Сниппет: phpThumbOn — создание превьюх с параметрами: src, w, h, zoom, rc, bg, sx, sy, sw, sh, fl, q, a, fp, cache, etc.
//
// ПАРАМЕТРЫ (POST поле "p", JSON):
//   action     : "list" | "get" | "remove" | "clean" (default "list")
//   hash       : хеш превью (для get/remove)
//   w, h       : ширина/высота для фильтра (для list)
//   limit, start : пагинация (default 50/0)
//   dry_run    : 1 — без удаления
//
// ЗАПУСК:
//   curl.exe -s -X POST "<API_URL>" -H "X-Api-Token: <TOKEN>" -H "X-Api-User: <API_USER>" `
//     --data-urlencode 'p={"action":"list","limit":20}'

$P = array();
if (isset($_POST['p'])) {
    $P = json_decode($_POST['p'], true);
    if (!is_array($P)) { throw new Exception('Некорректный JSON в параметре p: ' . json_last_error_msg()); }
}
$action = isset($P['action']) ? (string)$P['action'] : 'list';
$dry = !empty($P['dry_run']);

// ---- LIST ----
if ($action === 'list') {
    $limit = isset($P['limit']) ? (int)$P['limit'] : 50;
    $start = isset($P['start']) ? (int)$P['start'] : 0;
    $w = isset($P['w']) ? (int)$P['w'] : 0;
    $h = isset($P['h']) ? (int)$P['h'] : 0;

    $where = array();
    if ($w > 0) { $where['width'] = $w; }
    if ($h > 0) { $where['height'] = $h; }

    $total = $modx->getCount('ThumbImages', $where ?: null);
    $c = $modx->newQuery('ThumbImages', $where ?: null);
    $c->sortby('time', 'DESC');
    $c->limit($limit, $start);
    $items = $c->getCollectionIterator();
    $result = array();
    foreach ($items as $item) { $result[] = $item->toArray(); }

    echo json_encode(array('ok' => true, 'action' => 'list', 'total' => $total, 'count' => count($result), 'items' => $result), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return;
}

// ---- GET ----
if ($action === 'get') {
    $hash = isset($P['hash']) ? (string)$P['hash'] : '';
    if ($hash === '') { throw new Exception('Для action=get нужен параметр hash'); }
    $obj = $modx->getObject('ThumbImages', array('hash' => $hash));
    if (!$obj) {
        echo json_encode(array('ok' => false, 'error' => 'Превью не найдено: ' . $hash), JSON_UNESCAPED_UNICODE);
        return;
    }
    echo json_encode(array('ok' => true, 'action' => 'get', 'item' => $obj->toArray()), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return;
}

// ---- REMOVE ----
if ($action === 'remove') {
    $hash = isset($P['hash']) ? (string)$P['hash'] : '';
    if ($hash === '') { throw new Exception('Для action=remove нужен параметр hash'); }
    if ($dry) {
        $count = $modx->getCount('ThumbImages', array('hash' => $hash));
        echo json_encode(array('dry_run' => true, 'action' => 'remove', 'hash' => $hash, 'count' => $count), JSON_UNESCAPED_UNICODE);
        return;
    }
    $count = $modx->getCount('ThumbImages', array('hash' => $hash));
    $modx->removeCollection('ThumbImages', array('hash' => $hash));
    echo json_encode(array('ok' => true, 'action' => 'removed', 'hash' => $hash, 'count' => $count), JSON_UNESCAPED_UNICODE);
    return;
}

// ---- CLEAN (очистка всех превью) ----
if ($action === 'clean') {
    if ($dry) {
        $count = $modx->getCount('ThumbImages');
        echo json_encode(array('dry_run' => true, 'action' => 'clean', 'count' => $count), JSON_UNESCAPED_UNICODE);
        return;
    }
    $count = $modx->getCount('ThumbImages');
    $modx->removeCollection('ThumbImages');
    echo json_encode(array('ok' => true, 'action' => 'cleaned', 'count' => $count), JSON_UNESCAPED_UNICODE);
    return;
}

echo json_encode(array('ok' => false, 'error' => 'Неизвестное действие: ' . $action), JSON_UNESCAPED_UNICODE);
