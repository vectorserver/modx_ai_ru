<?php
// Автор: vectorserver
// skills/modalConsole.php — ИСТОРИЯ МОДАЛЬНОЙ КОНСОЛИ (modalconsole_history)
//
// Таблица: modx_modalconsole_history (code, result, createdon, user_id)
// Процессоры: clearhistory, console, exec, getfiles, gethistory, loadfile, savefile
//
// ПАРАМЕТРЫ (POST поле "p", JSON):
//   action     : "list" | "get" | "remove" | "clear" | "exec" (default "list")
//   code       : PHP-код для выполнения (для exec)
//   file       : путь файла (для loadfile/savefile/getfiles)
//   content    : содержимое файла (для savefile)
//   limit, start : пагинация для list (default 20/0)
//   dry_run    : 1 — без удаления
//
// ЗАПУСК:
//   curl.exe -s -X POST "<API_URL>" -H "X-Api-Token: <TOKEN>" -H "X-Api-User: <API_USER>" `
//     --data-urlencode 'p={"action":"list","limit":10}'
//   curl.exe -s -X POST "<API_URL>" -H "X-Api-Token: <TOKEN>" -H "X-Api-User: <API_USER>" `
//     --data-urlencode 'p={"action":"exec","code":"echo $modx->getCount(\'modResource\');"}'

$P = array();
if (isset($_POST['p'])) {
    $P = json_decode($_POST['p'], true);
    if (!is_array($P)) { throw new Exception('Некорректный JSON в параметре p: ' . json_last_error_msg()); }
}
$action = isset($P['action']) ? (string)$P['action'] : 'list';
$dry = !empty($P['dry_run']);

// ---- Утилиты ----
function mc_run_processor($action, $data) {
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

    $resp = mc_run_processor('modalconsole/gethistory', array('limit' => $limit, 'start' => $start));
    $out = $resp->getResponse();
    $total = isset($out['total']) ? (int)$out['total'] : 0;
    $items = isset($out['results']) ? (array)$out['results'] : array();
    echo json_encode(array('ok' => true, 'action' => 'list', 'total' => $total, 'count' => count($items), 'items' => $items), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return;
}

// ---- EXEC ----
if ($action === 'exec') {
    $code = isset($P['code']) ? (string)$P['code'] : '';
    if ($code === '') { throw new Exception('Для action=exec нужен параметр code'); }
    if ($dry) {
        echo json_encode(array('dry_run' => true, 'action' => 'exec', 'code_length' => strlen($code)), JSON_UNESCAPED_UNICODE);
        return;
    }
    $resp = mc_run_processor('modalconsole/exec', array('code' => $code));
    $result = $resp->getResponse();
    echo json_encode(array('ok' => true, 'action' => 'executed', 'code' => $code, 'result' => $result), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return;
}

// ---- GET FILES ----
if ($action === 'getfiles') {
    $path = isset($P['path']) ? (string)$P['path'] : '';
    $resp = mc_run_processor('modalconsole/getfiles', array('path' => $path));
    $out = $resp->getResponse();
    echo json_encode(array('ok' => true, 'action' => 'getfiles', 'path' => $path, 'files' => $out), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return;
}

// ---- LOAD FILE ----
if ($action === 'loadfile') {
    $file = isset($P['file']) ? (string)$P['file'] : '';
    if ($file === '') { throw new Exception('Для action=loadfile нужен параметр file'); }
    $resp = mc_run_processor('modalconsole/loadfile', array('file' => $file));
    $out = $resp->getResponse();
    echo json_encode(array('ok' => true, 'action' => 'loadfile', 'file' => $file, 'content' => isset($out['content']) ? $out['content'] : ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return;
}

// ---- SAVE FILE ----
if ($action === 'savefile') {
    $file = isset($P['file']) ? (string)$P['file'] : '';
    $content = isset($P['content']) ? (string)$P['content'] : '';
    if ($file === '') { throw new Exception('Для action=savefile нужен параметр file'); }
    if ($dry) {
        echo json_encode(array('dry_run' => true, 'action' => 'savefile', 'file' => $file, 'content_length' => strlen($content)), JSON_UNESCAPED_UNICODE);
        return;
    }
    $resp = mc_run_processor('modalconsole/savefile', array('file' => $file, 'content' => $content));
    $out = $resp->getResponse();
    echo json_encode(array('ok' => true, 'action' => 'savefile', 'file' => $file, 'result' => $out), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return;
}

// ---- CLEAR ----
if ($action === 'clear') {
    if ($dry) {
        $count = $modx->getCount('modModalconsoleHistory');
        echo json_encode(array('dry_run' => true, 'action' => 'clear', 'count' => $count), JSON_UNESCAPED_UNICODE);
        return;
    }
    $count = $modx->getCount('modModalconsoleHistory');
    mc_run_processor('modalconsole/clearhistory', array());
    echo json_encode(array('ok' => true, 'action' => 'cleared', 'count' => $count), JSON_UNESCAPED_UNICODE);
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
    $obj = $modx->getObject('modModalconsoleHistory', $id);
    if ($obj) { $obj->remove(); }
    echo json_encode(array('ok' => true, 'action' => 'removed', 'id' => $id), JSON_UNESCAPED_UNICODE);
    return;
}

echo json_encode(array('ok' => false, 'error' => 'Неизвестное действие: ' . $action), JSON_UNESCAPED_UNICODE);
