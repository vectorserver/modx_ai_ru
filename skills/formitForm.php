<?php
// Автор: vectorserver
// skills/formitForm.php — CRUD ФОРМ FormIt (FormItForm)
//
// Таблица: modx_formit_forms (form, context_key, values, ip, date, encrypted, encryption_type, hash)
// values — JSON (или зашифрованный AES-256-CBC) с полями отправленной формы.
//
// ПРАВИЛО ПРОЕКТА:
//   1) Основной путь — штатные процессоры formit/mgr/forms/getlist | remove.
//   2) Резервный путь — прямой xPDO API + logManagerAction.
//
// ПАРАМЕТРЫ (POST поле "p", JSON):
//   action     : "list" | "get" | "remove" | "clean" (default "list")
//   form       : имя формы для фильтра (необяз., для list)
//   context    : контекст для фильтра (необяз.)
//   limit      : кол-во записей для list (default 50)
//   start      : смещение для list (default 0)
//   sort       : поле сортировки (default date)
//   dir        : ASC/DESC (default DESC)
//   decrypt    : 1 — расшифровать values (default 0)
//   dry_run    : 1 — без удаления
//
// ЗАПУСК:
//   curl.exe -s -X POST "<API_URL>" -H "X-Api-Token: <TOKEN>" -H "X-Api-User: <API_USER>" `
//     --data-urlencode 'p={"action":"list","limit":20}'
//   curl.exe -s -X POST "<API_URL>" -H "X-Api-Token: <TOKEN>" -H "X-Api-User: <API_USER>" `
//     --data-urlencode 'p={"action":"get","form":"contact","decrypt":1}'
//   curl.exe -s -X POST "<API_URL>" -H "X-Api-Token: <TOKEN>" -H "X-Api-User: <API_USER>" `
//     --data-urlencode 'p={"action":"clean"}'

$P = array();
if (isset($_POST['p'])) {
    $P = json_decode($_POST['p'], true);
    if (!is_array($P)) { throw new Exception('Некорректный JSON в параметре p: ' . json_last_error_msg()); }
}
$action = isset($P['action']) ? (string)$P['action'] : 'list';
$decrypt = !empty($P['decrypt']);

// ---- Утилиты ----
function fi_processor_exists($action) {
    $base = MODX_CORE_PATH . 'model/modx/processors/';
    $action = ltrim($action, '/');
    return is_file($base . $action . '.class.php') || is_file($base . $action . '.php');
}
function fi_run_processor($action, $data) {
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
function fi_log_manager($act, $classKey, $id) {
    global $modx;
    $uid = ($modx->user && $modx->user->get('id')) ? (int)$modx->user->get('id') : null;
    $modx->logManagerAction($act, $classKey, (int)$id, $uid);
}
function fi_decrypt_values(FormItForm $form) {
    $val = $form->get('values');
    if (!$val || $val === '') { return null; }
    if (!$form->get('encrypted')) {
        $decoded = json_decode($val, true);
        return is_array($decoded) ? $decoded : null;
    }
    $decrypted = $form->decrypt($val);
    if ($decrypted === false) { return null; }
    $decoded = json_decode($decrypted, true);
    return is_array($decoded) ? $decoded : null;
}

// ---- LIST ----
if ($action === 'list') {
    $formFilter = isset($P['form']) ? (string)$P['form'] : '';
    $contextFilter = isset($P['context']) ? (string)$P['context'] : '';
    $limit = isset($P['limit']) ? (int)$P['limit'] : 50;
    $start = isset($P['start']) ? (int)$P['start'] : 0;
    $sort = isset($P['sort']) ? (string)$P['sort'] : 'date';
    $dir = isset($P['dir']) ? strtoupper((string)$P['dir']) : 'DESC';

    $data = array('limit' => $limit, 'start' => $start, 'sort' => $sort, 'dir' => $dir);
    if ($formFilter !== '') { $data['form'] = $formFilter; }
    if ($contextFilter !== '') { $data['context'] = $contextFilter; }

    $resp = fi_run_processor('formit/mgr/forms/getlist', $data);
    $out = $resp->getResponse();
    $total = isset($out['total']) ? (int)$out['total'] : 0;
    $items = isset($out['results']) ? (array)$out['results'] : array();

    // Расшифровка значений
    if ($decrypt) {
        foreach ($items as &$item) {
            $id = (int)$item['id'];
            $obj = $modx->getObject('FormItForm', $id);
            if ($obj) {
                $dec = fi_decrypt_values($obj);
                $item['values_decrypted'] = $dec;
                $item['values'] = $item['encrypted'] ? '[encrypted]' : $item['values'];
            }
        }
    }

    echo json_encode(array('ok' => true, 'action' => 'list', 'total' => $total, 'count' => count($items), 'items' => $items), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return;
}

// ---- GET ----
if ($action === 'get') {
    $formName = isset($P['form']) ? (string)$P['form'] : '';
    if ($formName === '') { throw new Exception('Для action=get нужен параметр form'); }

    // Ищем последнюю отправку для этой формы
    $criteria = array('form' => $formName);
    if (isset($P['context']) && $P['context'] !== '') { $criteria['context_key'] = (string)$P['context']; }

    $obj = $modx->getObject('FormItForm', $criteria);
    if (!$obj) {
        echo json_encode(array('ok' => false, 'error' => 'Форма не найдена: ' . $formName), JSON_UNESCAPED_UNICODE);
        return;
    }

    $item = $obj->toArray();
    if ($decrypt) {
        $dec = fi_decrypt_values($obj);
        $item['values_decrypted'] = $dec;
        $item['values'] = $obj->get('encrypted') ? '[encrypted]' : $item['values'];
    }

    echo json_encode(array('ok' => true, 'action' => 'get', 'item' => $item), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return;
}

// ---- CLEAN (очистка всех форм) ----
if ($action === 'clean') {
    $dry = !empty($P['dry_run']);
    if ($dry) {
        $count = $modx->getCount('FormItForm');
        echo json_encode(array('dry_run' => true, 'action' => 'clean', 'count' => $count), JSON_UNESCAPED_UNICODE);
        return;
    }
    $count = $modx->getCount('FormItForm');
    $modx->removeCollection('FormItForm', array());
    fi_log_manager('formit_clean', 'FormItForm', 0);
    echo json_encode(array('ok' => true, 'action' => 'cleaned', 'count' => $count), JSON_UNESCAPED_UNICODE);
    return;
}

// ---- REMOVE ----
if ($action === 'remove') {
    $formName = isset($P['form']) ? (string)$P['form'] : '';
    $dry = !empty($P['dry_run']);
    if ($formName === '') { throw new Exception('Для action=remove нужен параметр form'); }
    if ($dry) {
        $count = $modx->getCount('FormItForm', array('form' => $formName));
        echo json_encode(array('dry_run' => true, 'action' => 'remove', 'form' => $formName, 'count' => $count), JSON_UNESCAPED_UNICODE);
        return;
    }
    $count = $modx->getCount('FormItForm', array('form' => $formName));
    $modx->removeCollection('FormItForm', array('form' => $formName));
    fi_log_manager('formit_remove', 'FormItForm', 0);
    echo json_encode(array('ok' => true, 'action' => 'removed', 'form' => $formName, 'count' => $count), JSON_UNESCAPED_UNICODE);
    return;
}

echo json_encode(array('ok' => false, 'error' => 'Неизвестное действие: ' . $action), JSON_UNESCAPED_UNICODE);
