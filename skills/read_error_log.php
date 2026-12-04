<?php
// skills/read_error_log.php — Чтение последних N строк из error.log
// ПАРАМЕТРЫ (обычные POST-поля):
//   lines = количество строк (default 10)
//   file = имя файла лога (default error.log)
//
// ЗАПУСК:
//   curl.exe -s -X POST $API_URL -H "X-Api-Token: $TOKEN" -H "X-Api-User: $USER" `
//     --data-urlencode "code@skills/read_error_log.php" -d "lines=20"

$P = [];
foreach ($_POST as $k => $v) { if ($k !== 'code' && $k !== 'token') { $P[$k] = $v; } }

$lines = isset($P['lines']) ? max(1, min(200, (int)$P['lines'])) : 10;
$logFile = isset($P['file']) ? (string)$P['file'] : 'error.log';

// Путь к логам MODX
$logPath = MODX_BASE_PATH . 'core/cache/logs/' . $logFile;

if (!file_exists($logPath)) {
    echo json_encode(['error' => "File not found: $logPath"], JSON_UNESCAPED_UNICODE);
    exit;
}

$allLines = file($logPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
if ($allLines === false) {
    echo json_encode(['error' => 'Cannot read log file'], JSON_UNESCAPED_UNICODE);
    exit;
}

$totalLines = count($allLines);
$recent = array_slice($allLines, -$lines);

echo json_encode([
    'file' => $logFile,
    'path' => $logPath,
    'total_lines' => $totalLines,
    'showing' => count($recent),
    'lines' => $recent,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
