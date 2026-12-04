<?php
// Автор: vectorserver
// skills/browser.php — ФАЙЛОВЫЙ БРАУЗЕР (browser/file/*, browser/directory/*)
//
// Штатные процессоры MODX для файлового менеджера:
//   browser/file/getlist   — список файлов в директории
//   browser/file/get       — информация о файле
//   browser/file/create    — создать файл
//   browser/file/update    — обновить содержимое файла
//   browser/file/rename    — переименовать файл
//   browser/file/remove    — удалить файл
//   browser/file/upload    — загрузить файл
//   browser/directory/getlist — список директорий
//   browser/directory/create — создать директорию
//
// ПАРАМЕТРЫ (POST поле "p", JSON):
//   action     : "file_list" | "file_get" | "file_create" | "file_update" | "file_remove" | "dir_list" | "dir_create" (default "file_list")
//   path       : путь в файловой системе (default /)
//   src        : ID media source (default 1)
//   content    : содержимое файла (для create/update)
//   name       : новое имя (для rename/create)
//   target     : целевой путь (для rename)
//   dry_run    : 1 — без сохранения
//
// ЗАПУСК:
//   curl.exe -s -X POST "<API_URL>" -H "X-Api-Token: <TOKEN>" -H "X-Api-User: <API_USER>" `
//     --data-urlencode 'p={"action":"file_list","path":"/"}'
//   curl.exe -s -X POST "<API_URL>" -H "X-Api-Token: <TOKEN>" -H "X-Api-User: <API_USER>" `
//     --data-urlencode 'p={"action":"file_create","path":"/test.txt","content":"hello"}'

$P = array();
if (isset($_POST['p'])) {
    $P = json_decode($_POST['p'], true);
    if (!is_array($P)) { throw new Exception('Некорректный JSON в параметре p: ' . json_last_error_msg()); }
}
$action = isset($P['action']) ? (string)$P['action'] : 'file_list';
$basePath = isset($P['path']) ? rtrim((string)$P['path'], '/\\') : '';
$src = isset($P['src']) ? (int)$P['src'] : 1;
$dry = !empty($P['dry_run']);

// ---- Утилиты ----
function br_run_processor($action, $data) {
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

// ---- FILE LIST ----
if ($action === 'file_list') {
    $data = array('path' => $basePath, 'src' => $src);
    $resp = br_run_processor('browser/file/getlist', $data);
    $out = $resp->getResponse();
    $files = isset($out['results']) ? (array)$out['results'] : array();
    echo json_encode(array('ok' => true, 'action' => 'file_list', 'path' => $basePath, 'count' => count($files), 'files' => $files), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return;
}

// ---- FILE GET ----
if ($action === 'file_get') {
    $data = array('path' => $basePath, 'src' => $src);
    $resp = br_run_processor('browser/file/get', $data);
    $out = $resp->getResponse();
    echo json_encode(array('ok' => true, 'action' => 'file_get', 'path' => $basePath, 'file' => $out), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return;
}

// ---- DIR LIST ----
if ($action === 'dir_list') {
    $data = array('path' => $basePath, 'src' => $src);
    $resp = br_run_processor('browser/directory/getlist', $data);
    $out = $resp->getResponse();
    $dirs = isset($out['results']) ? (array)$out['results'] : array();
    echo json_encode(array('ok' => true, 'action' => 'dir_list', 'path' => $basePath, 'count' => count($dirs), 'directories' => $dirs), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return;
}

// ---- DIR CREATE ----
if ($action === 'dir_create') {
    $dirName = isset($P['name']) ? (string)$P['name'] : '';
    if ($dirName === '') { throw new Exception('Для dir_create нужен параметр name'); }
    if ($dry) {
        echo json_encode(array('dry_run' => true, 'action' => 'dir_create', 'path' => $basePath . '/' . $dirName), JSON_UNESCAPED_UNICODE);
        return;
    }
    br_run_processor('browser/directory/create', array(
        'path' => $basePath . '/' . $dirName,
        'src' => $src,
    ));
    echo json_encode(array('ok' => true, 'action' => 'dir_created', 'path' => $basePath . '/' . $dirName), JSON_UNESCAPED_UNICODE);
    return;
}

// ---- FILE CREATE ----
if ($action === 'file_create') {
    $content = isset($P['content']) ? (string)$P['content'] : '';
    if ($dry) {
        echo json_encode(array('dry_run' => true, 'action' => 'file_create', 'path' => $basePath, 'content_length' => strlen($content)), JSON_UNESCAPED_UNICODE);
        return;
    }
    br_run_processor('browser/file/create', array(
        'path' => $basePath,
        'src' => $src,
        'data' => $content,
    ));
    echo json_encode(array('ok' => true, 'action' => 'file_created', 'path' => $basePath), JSON_UNESCAPED_UNICODE);
    return;
}

// ---- FILE UPDATE ----
if ($action === 'file_update') {
    $content = isset($P['content']) ? (string)$P['content'] : '';
    if ($dry) {
        echo json_encode(array('dry_run' => true, 'action' => 'file_update', 'path' => $basePath, 'content_length' => strlen($content)), JSON_UNESCAPED_UNICODE);
        return;
    }
    br_run_processor('browser/file/update', array(
        'path' => $basePath,
        'src' => $src,
        'data' => $content,
    ));
    echo json_encode(array('ok' => true, 'action' => 'file_updated', 'path' => $basePath), JSON_UNESCAPED_UNICODE);
    return;
}

// ---- FILE RENAME ----
if ($action === 'file_rename') {
    $target = isset($P['target']) ? (string)$P['target'] : '';
    if ($target === '') { throw new Exception('Для file_rename нужен параметр target'); }
    br_run_processor('browser/file/rename', array(
        'path' => $basePath,
        'target' => $target,
        'src' => $src,
    ));
    echo json_encode(array('ok' => true, 'action' => 'file_renamed', 'from' => $basePath, 'to' => $target), JSON_UNESCAPED_UNICODE);
    return;
}

// ---- FILE REMOVE ----
if ($action === 'file_remove') {
    if ($dry) {
        echo json_encode(array('dry_run' => true, 'action' => 'file_remove', 'path' => $basePath), JSON_UNESCAPED_UNICODE);
        return;
    }
    br_run_processor('browser/file/remove', array(
        'path' => $basePath,
        'src' => $src,
    ));
    echo json_encode(array('ok' => true, 'action' => 'file_removed', 'path' => $basePath), JSON_UNESCAPED_UNICODE);
    return;
}

echo json_encode(array('ok' => false, 'error' => 'Неизвестное действие: ' . $action), JSON_UNESCAPED_UNICODE);
