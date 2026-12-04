<?php
// Автор: vectorserver
// skills/ticket.php — CRUD СТАТЕЙ TICKETS (Ticket extends modResource)
//
// Ticket и TicketsSection — это modResource с дополнительной логикой Tickets.
// Таблицы: modx_tickets_* (comments, threads, votes, stars, views, files, queue, authors, totals)
//
// ПАРАМЕТРЫ (POST поле "p", JSON):
//   action     : "list" | "get" | "create" | "update" | "remove" | "publish" | "unpublish" | "undelete" (default "list")
//   id         : ID ресурса (для get/update/remove/publish/unpublish/undelete)
//   pagetitle  : заголовок (для create)
//   class_key  : "Ticket" или "TicketsSection" (default "Ticket")
//   section_id : ID раздела для статьи (для create)
//   content    : контент (для create/update)
//   limit, start : пагинация для list (default 20/0)
//   sort       : поле сортировки (default createdon)
//   dir        : ASC/DESC (default DESC)
//   dry_run    : 1 — без сохранения
//
// ЗАПУСК:
//   curl.exe -s -X POST "<API_URL>" -H "X-Api-Token: <TOKEN>" -H "X-Api-User: <API_USER>" `
//     --data-urlencode 'p={"action":"list","class_key":"Ticket","limit":10}'
//   curl.exe -s -X POST "<API_URL>" -H "X-Api-Token: <TOKEN>" -H "X-Api-User: <API_USER>" `
//     --data-urlencode 'p={"action":"create","pagetitle":"Новая статья","class_key":"Ticket","section_id":5}'

$P = array();
if (isset($_POST['p'])) {
    $P = json_decode($_POST['p'], true);
    if (!is_array($P)) { throw new Exception('Некорректный JSON в параметре p: ' . json_last_error_msg()); }
}
$action = isset($P['action']) ? (string)$P['action'] : 'list';
$dry = !empty($P['dry_run']);

// ---- Утилиты ----
function tk_processor_exists($action) {
    $base = MODX_CORE_PATH . 'model/modx/processors/';
    $action = ltrim($action, '/');
    return is_file($base . $action . '.class.php') || is_file($base . $action . '.php');
}
function tk_run_processor($action, $data) {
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
    $classKey = isset($P['class_key']) ? (string)$P['class_key'] : 'Ticket';
    $limit = isset($P['limit']) ? (int)$P['limit'] : 20;
    $start = isset($P['start']) ? (int)$P['start'] : 0;
    $sort = isset($P['sort']) ? (string)$P['sort'] : 'createdon';
    $dir = isset($P['dir']) ? strtoupper((string)$P['dir']) : 'DESC';
    $query = isset($P['query']) ? (string)$P['query'] : '';

    $data = array('class_key' => $classKey, 'limit' => $limit, 'start' => $start, 'sort' => $sort, 'dir' => $dir);
    if ($query !== '') { $data['query'] = $query; }

    $resp = tk_run_processor('tickets/mgr/ticket/getlist', $data);
    $out = $resp->getResponse();
    $total = isset($out['total']) ? (int)$out['total'] : 0;
    $items = isset($out['results']) ? (array)$out['results'] : array();
    echo json_encode(array('ok' => true, 'action' => 'list', 'class_key' => $classKey, 'total' => $total, 'count' => count($items), 'items' => $items), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return;
}

// ---- GET ----
if ($action === 'get') {
    $id = isset($P['id']) ? (int)$P['id'] : 0;
    if ($id === 0) { throw new Exception('Для action=get нужен параметр id'); }
    $res = $modx->getObject('modResource', $id);
    if (!$res) {
        echo json_encode(array('ok' => false, 'error' => 'Ресурс не найден: #' . $id), JSON_UNESCAPED_UNICODE);
        return;
    }
    $classKey = (string)$res->get('class_key');
    $comments = $modx->getCount('TicketComment', array('parent_id' => $id));
    echo json_encode(array('ok' => true, 'action' => 'get', 'item' => array(
        'id' => (int)$res->get('id'),
        'class_key' => $classKey,
        'pagetitle' => (string)$res->get('pagetitle'),
        'alias' => (string)$res->get('alias'),
        'content' => (string)$res->getContent(),
        'createdby' => (int)$res->get('createdby'),
        'createdon' => (string)$res->get('createdon'),
        'publishedon' => (string)$res->get('publishedon'),
        'published' => (int)$res->get('published'),
        'deleted' => (int)$res->get('deleted'),
        'parent_id' => (int)$res->get('parent'),
        'comments_count' => $comments,
    )), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return;
}

// ---- REMOVE ----
if ($action === 'remove') {
    $id = isset($P['id']) ? (int)$P['id'] : 0;
    if ($id === 0) { throw new Exception('Для action=remove нужен параметр id'); }
    $res = $modx->getObject('modResource', $id);
    if (!$res) { throw new Exception('Ресурс не найден: #' . $id); }
    if ($dry) {
        echo json_encode(array('dry_run' => true, 'action' => 'remove', 'id' => $id, 'pagetitle' => (string)$res->get('pagetitle')), JSON_UNESCAPED_UNICODE);
        return;
    }
    tk_run_processor('tickets/mgr/ticket/delete', array('id' => $id));
    echo json_encode(array('ok' => true, 'action' => 'removed', 'id' => $id, 'pagetitle' => (string)$res->get('pagetitle')), JSON_UNESCAPED_UNICODE);
    return;
}

// ---- PUBLISH / UNPUBLISH / UNDELETE ----
if (in_array($action, array('publish', 'unpublish', 'undelete'))) {
    $id = isset($P['id']) ? (int)$P['id'] : 0;
    if ($id === 0) { throw new Exception('Для action=' . $action . ' нужен параметр id'); }
    $res = $modx->getObject('modResource', $id);
    if (!$res) { throw new Exception('Ресурс не найден: #' . $id); }

    $procMap = array('publish' => 'tickets/mgr/ticket/publish', 'unpublish' => 'tickets/mgr/ticket/unpublish', 'undelete' => 'tickets/mgr/ticket/undelete');
    tk_run_processor($procMap[$action], array('id' => $id));
    echo json_encode(array('ok' => true, 'action' => $action . 'ed', 'id' => $id, 'pagetitle' => (string)$res->get('pagetitle')), JSON_UNESCAPED_UNICODE);
    return;
}

// ---- CREATE / UPDATE ----
if (in_array($action, array('create', 'update'))) {
    $classKey = isset($P['class_key']) ? (string)$P['class_key'] : 'Ticket';
    $pagetitle = isset($P['pagetitle']) ? (string)$P['pagetitle'] : '';
    if ($pagetitle === '') { throw new Exception('Обязателен параметр pagetitle для action: ' . $action); }

    $id = isset($P['id']) ? (int)$P['id'] : 0;
    $res = $id ? $modx->getObject('modResource', $id) : null;
    $isNew = !$res;

    $content = isset($P['content']) ? (string)$P['content'] : '';
    $sectionId = isset($P['section_id']) ? (int)$P['section_id'] : 0;
    $parent = $isNew ? ($sectionId ?: 0) : (int)$res->get('parent');

    if ($dry) {
        echo json_encode(array('dry_run' => true, 'action' => $action, 'class_key' => $classKey, 'pagetitle' => $pagetitle, 'parent' => $parent), JSON_UNESCAPED_UNICODE);
        return;
    }

    $data = array('class_key' => $classKey, 'pagetitle' => $pagetitle, 'content' => $content, 'parent' => $parent);
    if ($action === 'update' && $res) { $data['id'] = $id; }

    try {
        $procAction = 'tickets/mgr/ticket/' . ($action === 'create' ? 'create' : 'update');
        tk_run_processor($procAction, $data);
        echo json_encode(array('ok' => true, 'via' => 'processor', 'action' => ($isNew ? 'created' : 'updated'), 'id' => (int)$res->get('id'), 'class_key' => $classKey, 'pagetitle' => $pagetitle), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    } catch (Throwable $e) {
        echo json_encode(array('ok' => false, 'error' => $e->getMessage()), JSON_UNESCAPED_UNICODE);
    }
    return;
}

echo json_encode(array('ok' => false, 'error' => 'Неизвестное действие: ' . $action), JSON_UNESCAPED_UNICODE);
