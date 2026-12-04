<?php
// Автор: vectorserver
// skills/versionX.php — ВЕРСИИ РЕСУРСОВ VersionX (vxResource)
//
// Таблица: modx_vx_resource (version_id, content_id, class, saved, mode, content)
// mode: create/update/delete/publish/unpublish/undelete
//
// ПАРАМЕТРЫ (POST поле "p", JSON):
//   action     : "list" | "get" | "revert" | "clean" (default "list")
//   content_id : ID ресурса (обязательно для list/get/revert)
//   version_id : ID версии (для get/revert)
//   limit, start : пагинация для list (default 20/0)
//   sort       : поле сортировки (default version_id)
//   dir        : ASC/DESC (default DESC)
//   dry_run    : 1 — без сохранения
//
// ЗАПУСК:
//   curl.exe -s -X POST "<API_URL>" -H "X-Api-Token: <TOKEN>" -H "X-Api-User: <API_USER>" `
//     --data-urlencode 'p={"action":"list","content_id":1,"limit":10}'
//   curl.exe -s -X POST "<API_URL>" -H "X-Api-Token: <TOKEN>" -H "X-Api-User: <API_USER>" `
//     --data-urlencode 'p={"action":"revert","content_id":1,"version_id":42}'

$P = array();
if (isset($_POST['p'])) {
    $P = json_decode($_POST['p'], true);
    if (!is_array($P)) { throw new Exception('Некорректный JSON в параметре p: ' . json_last_error_msg()); }
}
$action = isset($P['action']) ? (string)$P['action'] : 'list';
$dry = !empty($P['dry_run']);

// ---- Утилиты ----
function vx_run_processor($action, $data) {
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
    $contentId = isset($P['content_id']) ? (int)$P['content_id'] : 0;
    if ($contentId === 0) { throw new Exception('Для action=list нужен параметр content_id'); }
    $limit = isset($P['limit']) ? (int)$P['limit'] : 20;
    $start = isset($P['start']) ? (int)$P['start'] : 0;
    $sort = isset($P['sort']) ? (string)$P['sort'] : 'version_id';
    $dir = isset($P['dir']) ? strtoupper((string)$P['dir']) : 'DESC';
    $query = isset($P['query']) ? (string)$P['query'] : '';

    $data = array('resource' => $contentId, 'limit' => $limit, 'start' => $start, 'sort' => $sort, 'dir' => $dir);
    if ($query !== '') { $data['query'] = $query; }

    $resp = vx_run_processor('versionx/mgr/resources/getlist', $data);
    $out = $resp->getResponse();
    $total = isset($out['total']) ? (int)$out['total'] : 0;
    $items = isset($out['results']) ? (array)$out['results'] : array();

    // Получаем полные данные каждой версии
    $fullItems = array();
    foreach ($items as $item) {
        $vid = (int)$item['id'];
        $ver = $modx->getObject('vxResource', array('content_id' => $contentId, 'version_id' => $vid));
        if ($ver) {
            $ta = $ver->toArray('', false, true);
            $fullItems[] = array(
                'version_id' => $ta['version_id'],
                'content_id' => $ta['content_id'],
                'class' => $ta['class'],
                'saved' => $ta['saved'],
                'mode' => $ta['mode'],
                'content' => isset($ta['content']) ? $ta['content'] : '',
                'pagetitle' => isset($ta['pagetitle']) ? $ta['pagetitle'] : '',
                'alias' => isset($ta['alias']) ? $ta['alias'] : '',
                'published' => isset($ta['published']) ? $ta['published'] : 0,
            );
        }
    }

    echo json_encode(array('ok' => true, 'action' => 'list', 'content_id' => $contentId, 'total' => $total, 'count' => count($fullItems), 'items' => $fullItems), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return;
}

// ---- GET ----
if ($action === 'get') {
    $contentId = isset($P['content_id']) ? (int)$P['content_id'] : 0;
    $versionId = isset($P['version_id']) ? (int)$P['version_id'] : 0;
    if ($contentId === 0 || $versionId === 0) { throw new Exception('Нужны параметры content_id и version_id'); }

    $ver = $modx->getObject('vxResource', array('content_id' => $contentId, 'version_id' => $versionId));
    if (!$ver) {
        echo json_encode(array('ok' => false, 'error' => 'Версия не найдена: #' . $versionId), JSON_UNESCAPED_UNICODE);
        return;
    }

    $ta = $ver->toArray('', false, true);
    echo json_encode(array('ok' => true, 'action' => 'get', 'item' => array(
        'version_id' => $ta['version_id'],
        'content_id' => $ta['content_id'],
        'class' => $ta['class'],
        'saved' => $ta['saved'],
        'mode' => $ta['mode'],
        'pagetitle' => isset($ta['pagetitle']) ? $ta['pagetitle'] : '',
        'alias' => isset($ta['alias']) ? $ta['alias'] : '',
        'content' => isset($ta['content']) ? $ta['content'] : '',
        'published' => isset($ta['published']) ? $ta['published'] : 0,
    )), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return;
}

// ---- REVERT ----
if ($action === 'revert') {
    $contentId = isset($P['content_id']) ? (int)$P['content_id'] : 0;
    $versionId = isset($P['version_id']) ? (int)$P['version_id'] : 0;
    if ($contentId === 0 || $versionId === 0) { throw new Exception('Нужны параметры content_id и version_id'); }

    if ($dry) {
        $ver = $modx->getObject('vxResource', array('content_id' => $contentId, 'version_id' => $versionId));
        $pt = $ver ? (string)$ver->get('pagetitle') : '';
        echo json_encode(array('dry_run' => true, 'action' => 'revert', 'content_id' => $contentId, 'version_id' => $versionId, 'pagetitle' => $pt), JSON_UNESCAPED_UNICODE);
        return;
    }

    $ver = $modx->getObject('vxResource', array('content_id' => $contentId, 'version_id' => $versionId));
    if (!$ver) { throw new Exception('Версия не найдена: #' . $versionId); }

    $result = $ver->revert();
    if (!$result) {
        echo json_encode(array('ok' => false, 'error' => 'Не удалось откатить версию #' . $versionId), JSON_UNESCAPED_UNICODE);
        return;
    }

    $modx->runProcessor('system/clearcache');
    echo json_encode(array('ok' => true, 'action' => 'reverted', 'content_id' => $contentId, 'version_id' => $versionId), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return;
}

// ---- CLEAN (очистка всех версий) ----
if ($action === 'clean') {
    if ($dry) {
        $count = $modx->getCount('vxResource');
        echo json_encode(array('dry_run' => true, 'action' => 'clean', 'count' => $count), JSON_UNESCAPED_UNICODE);
        return;
    }
    $count = $modx->getCount('vxResource');
    $modx->removeCollection('vxResource');
    echo json_encode(array('ok' => true, 'action' => 'cleaned', 'count' => $count), JSON_UNESCAPED_UNICODE);
    return;
}

echo json_encode(array('ok' => false, 'error' => 'Неизвестное действие: ' . $action), JSON_UNESCAPED_UNICODE);
