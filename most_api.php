<?php
// Автор: vectorserver
//Это заготовка для сервера ее вообще не трогать агентам
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);
// ================= НАСТРОЙКИ БЕЗОПАСНОСТИ =================
define('API_SECRET_TOKEN', '7777777777777777777777777777777777');
define('ALLOWED_IP', ''); // Оставьте пустым, если IP динамический
// ==========================================================

header('Content-Type: application/json; charset=utf-8');

// Авто-конвертация входных данных из Windows-1251 в UTF-8, если PowerShell отправил не в UTF-8
array_walk_recursive($_POST, function (&$val) {
    if (is_string($val) && !mb_check_encoding($val, 'UTF-8')) {
        $val = mb_convert_encoding($val, 'UTF-8', 'Windows-1251');
    }
});


// 1. Проверка метода
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    die(json_encode(['success' => false, 'error' => 'Method Not Allowed']));
}

// 2. Проверка IP (если задан)
if (ALLOWED_IP !== '' && ($_SERVER['REMOTE_ADDR'] ?? '') !== ALLOWED_IP) {
    http_response_code(403);
    die(json_encode(['success' => false, 'error' => 'IP Forbidden']));
}

// 3. Проверка секретного токена
$token = $_SERVER['HTTP_X_API_TOKEN'] ?? ($_POST['token'] ?? '');
if (!hash_equals(API_SECRET_TOKEN, (string)$token)) {
    http_response_code(403);
    die(json_encode(['success' => false, 'error' => 'Invalid Token']));
}

// 4. Инициализация MODX 2.8.9 в режиме API
define('MODX_API_MODE', true);
require_once dirname(__FILE__) . '/index.php';

$modx->getService('error', 'error.modError');
$modx->setLogLevel(modX::LOG_LEVEL_ERROR);
$modx->setLogTarget('ECHO');
$modx->initialize('mgr');

// 5. Подгрузка пользователя из X-Api-User (по умолчанию 'admin', если не передан)
$apiUsername = trim((string)($_SERVER['HTTP_X_API_USER'] ?? ($_POST['user'] ?? 'admin')));

/** @var modUser $user */
$user = $modx->getObject('modUser', ['username' => $apiUsername]);
if (!$user) {
    http_response_code(403);
    die(json_encode([
        'success' => false,
        'error'   => "Пользователь MODX '{$apiUsername}' не найден. Создайте его в админке."
    ], JSON_UNESCAPED_UNICODE));
}

if (!$user->get('active')) {
    http_response_code(403);
    die(json_encode([
        'success' => false,
        'error'   => "Пользователь MODX '{$apiUsername}' заблокирован (не активен)."
    ], JSON_UNESCAPED_UNICODE));
}

// Авторизуем пользователя в текущем контексте mgr (чтобы заполнялись createdby / editedby и работали права)
$modx->user = $user;
$modx->getUser('mgr', true);

// 6. Выполнение переданного кода
$code = $_POST['code'] ?? '';
if (trim($code) === '') {
    die(json_encode(['success' => false, 'error' => 'Empty code']));
}

// Убираем открывающий тег <?php если есть
$code = preg_replace('/^\s*<\?php\s*/i', '', $code);

ob_start();
try {
    eval($code);
    $output = ob_get_clean();
    echo json_encode([
        'success' => true,
        'user'    => $user->get('username') . ' (ID: ' . $user->get('id') . ')',
        'output'  => $output,
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    ob_end_clean();
    echo json_encode([
        'success' => false,
        'error'   => $e->getMessage() . ' (Line: ' . $e->getLine() . ')',
    ], JSON_UNESCAPED_UNICODE);
}
