<?php
// Автор: vectorserver
// skills/errorLog.php — ЧТЕНИЕ И ОЧИСТКА ЛОГА ОШИБОК MODX
//
// Штатные процессоры:
//   system/errorlog/getlist   — чтение лога ошибок
//   system/errorlog/clear     — очистка лога ошибок
//
// ПАРАМЕТРЫ (POST поле "p", JSON):
//   action     : "list" | "clear" (default "list")
//   limit      : макс. строк для list (default 100)
//   offset     : смещение для list (default 0)
//   level      : уровень логирования для фильтра (0=debug,1=info,2=warn,3=error,4=critical,5=emergency)
//
// ЗАПУСК:
//   curl.exe -s -X POST "<API_URL>" -H "X-Api-Token: <TOKEN>" -H "X-Api-User: <API_USER>" `
//     --data-urlencode 'p={"action":"list","limit":50}'
//   curl.exe -s -X POST "<API_URL>" -H "X-Api-Token: <TOKEN>" -H "X-Api-User: <API_USER>" `
//     --data-urlencode 'p={"action":"clear"}'

$P = array();
if (isset($_POST['p'])) {
    $P = json_decode($_POST['p'], true);
    if (!is_array($P)) { throw new Exception('Некорректный JSON в параметре p: ' . json_last_error_msg()); }
}
$action = isset($P['action']) ? (string)$P['action'] : 'list';

// ---- Утилиты ----
function el_run_processor($action, $data) {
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
    $limit = isset($P['limit']) ? (int)$P['limit'] : 100;
    $offset = isset($P['offset']) ? (int)$P['offset'] : 0;
    $level = isset($P['level']) ? (int)$P['level'] : null;

    // Читаем лог напрямую — в MODX 2.8.9 нет процессора system/errorlog/getlist
    // Логи пишутся в $logTarget['options']['filepath'] . $logTarget['options']['filename']
    $logTarget = $modx->getLogTarget();
    if (!is_array($logTarget)) { $logTarget = array('options' => array()); }
    $filename = $modx->getOption('filename', $logTarget['options'], 'error.log', true);
    $filepath = $modx->getOption('filepath', $logTarget['options'], $modx->getCachePath() . xPDOCacheManager::LOG_DIR, true);
    $file = rtrim($filepath, '/') . '/' . $filename;

    if (!file_exists($file)) {
        echo json_encode(array('ok' => true, 'action' => 'list', 'total' => 0, 'count' => 0, 'entries' => array(), 'path' => $file), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return;
    }

    $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    $total = count($lines);

    // Фильтр по уровню
    if ($level !== null) {
        $levelMap = array(0 => 'DEBUG', 1 => 'INFO', 2 => 'NOTICE', 3 => 'WARN', 4 => 'ERROR', 5 => 'CRITICAL', 6 => 'ALERT', 7 => 'EMERGENCY');
        $levelName = isset($levelMap[$level]) ? $levelMap[$level] : '';
        if ($levelName !== '') {
            $lines = array_values(array_filter($lines, function($line) use ($levelName) {
                return stripos($line, $levelName) !== false;
            }));
        }
        $total = count($lines);
    }

    // Пагинация (последние N записей)
    $lines = array_slice($lines, $offset, $limit);
    $entries = array();
    foreach ($lines as $line) {
        // Формат MODX: [YYYY-MM-DD HH:MM:SS @@ LEVEL] message
        if (preg_match('/^\[(\d{4}-\d{2}-\d{2}\s\d{2}:\d{2}:\d{2})\s@@\s(\w+)\]\s*(.*)$/u', $line, $m)) {
            $entries[] = array(
                'datetime' => $m[1],
                'level' => $m[2],
                'message' => $m[3],
            );
        } else {
            $entries[] = array('raw' => $line);
        }
    }

    echo json_encode(array(
        'ok' => true,
        'action' => 'list',
        'total' => $total,
        'count' => count($entries),
        'offset' => $offset,
        'limit' => $limit,
        'entries' => $entries,
        'path' => $file,
    ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return;
}

// ---- CLEAR ----
if ($action === 'clear') {
    $resp = el_run_processor('system/errorlog/clear', array());
    $result = $resp->getResponse();
    echo json_encode(array(
        'ok' => true,
        'action' => 'cleared',
        'log_file' => isset($result['name']) ? $result['name'] : '',
        'content' => isset($result['log']) ? $result['log'] : '',
        'tooLarge' => isset($result['tooLarge']) ? (bool)$result['tooLarge'] : false,
    ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return;
}

echo json_encode(array('ok' => false, 'error' => 'Неизвестное действие: ' . $action), JSON_UNESCAPED_UNICODE);
