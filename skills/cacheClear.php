<?php
// Автор: vectorserver
// skills/cacheClear.php — ОЧИСТКА КЭША MODX
//
// Вызывает штатный процессор system/clearcache, который:
//   - очищает авто-публикацию, системные/контекстные настройки, элементы, ресурсы
//   - вызывает OnBeforeCacheUpdate / OnSiteRefresh
//   - пишет clear_cache в журнал менеджера
//
// ПАРАМЕТРЫ (POST поле "p", JSON):
//   contexts     : CSV или JSON массив контекстов (default все: web,mgr)
//   publishing   : 1/0 (default 1)
//   media_sources: 1/0 (default 0)
//   lexicons     : 1/0 (default 1)
//   elements     : 1/0 (default 1)
//   menu         : 1/0 (default 0)
//   action_map   : 1/0 (default 0)
//
// ЗАПУСК:
//   curl.exe -s -X POST "<API_URL>" -H "X-Api-Token: <TOKEN>" -H "X-Api-User: <API_USER>" `
//     --data-urlencode 'p={"contexts":"web"}'

$P = array();
if (isset($_POST['p'])) {
    $P = json_decode($_POST['p'], true);
    if (!is_array($P)) { throw new Exception('Некорректный JSON в параметре p: ' . json_last_error_msg()); }
}

// ---- Утилиты ----
function cc_run_processor($action, $data) {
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

// ---- Парсим контексты ----
$contexts = array();
if (isset($P['contexts'])) {
    $c = $P['contexts'];
    if (is_array($c)) { $contexts = array_map('trim', $c); }
    else { $contexts = array_map('trim', explode(',', (string)$c)); }
}
if (empty($contexts)) { $contexts = array('web', 'mgr'); }

// ---- Параметры процессора ----
$data = array('contexts' => $contexts);
if (array_key_exists('publishing', $P)) { $data['publishing'] = (bool)$P['publishing']; }
if (array_key_exists('media_sources', $P)) { $data['media_sources'] = (bool)$P['media_sources']; }
if (array_key_exists('lexicons', $P)) { $data['lexicons'] = (bool)$P['lexicons']; }
if (array_key_exists('elements', $P)) { $data['elements'] = (bool)$P['elements']; }
if (array_key_exists('menu', $P)) { $data['menu'] = (bool)$P['menu']; }
if (array_key_exists('action_map', $P)) { $data['action_map'] = (bool)$P['action_map']; }

try {
    $resp = cc_run_processor('system/clearcache', $data);
    $results = $resp->getResponse();
    echo json_encode(array(
        'ok' => true,
        'action' => 'cache_cleared',
        'contexts' => $contexts,
        'results' => $results,
    ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    echo json_encode(array('ok' => false, 'error' => $e->getMessage()), JSON_UNESCAPED_UNICODE);
}
