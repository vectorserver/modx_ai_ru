<?php
// Автор: vectorserver
// skills/ajaxForm.php — AJAX-ФОРМЫ AjaxForm
//
// Сниппет: AjaxForm — рендер и обработка форм через AJAX.
// Без собственной БД: использует чанки для валидации и обработки.
//
// ПАРАМЕТРЫ (POST поле "p", JSON):
//   action     : "validate" | "info" (default "info")
//   form_chunk : имя чанка формы (для validate)
//   success_chunk : чанк успеха (для validate)
//   hooks : массив хуков (для validate)
//   rules : JSON-строка правил валидации (для validate)
//
// ЗАПУСК:
//   curl.exe -s -X POST "<API_URL>" -H "X-Api-Token: <TOKEN>" -H "X-Api-User: <API_USER>" `
//     --data-urlencode 'p={"action":"info"}'

$P = array();
if (isset($_POST['p'])) {
    $P = json_decode($_POST['p'], true);
    if (!is_array($P)) { throw new Exception('Некорректный JSON в параметре p: ' . json_last_error_msg()); }
}
$action = isset($P['action']) ? (string)$P['action'] : 'info';

// ---- INFO ----
if ($action === 'info') {
    // Получаем информацию о сниппете AjaxForm
    $snippet = $modx->getObject('modSnippet', array('name' => 'AjaxForm'));
    if (!$snippet) {
        echo json_encode(array('ok' => false, 'error' => 'Сниппет AjaxForm не найден'), JSON_UNESCAPED_UNICODE);
        return;
    }
    echo json_encode(array('ok' => true, 'action' => 'info', 'snippet' => array(
        'id' => (int)$snippet->get('id'),
        'name' => (string)$snippet->get('name'),
        'description' => (string)$snippet->get('description'),
        'properties' => $snippet->getProperties(),
    )), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return;
}

// ---- VALIDATE ----
if ($action === 'validate') {
    $formChunk = isset($P['form_chunk']) ? (string)$P['form_chunk'] : '';
    $rules = isset($P['rules']) ? (string)$P['rules'] : '';
    $hooks = isset($P['hooks']) ? (string)$P['hooks'] : '';
    $successChunk = isset($P['success_chunk']) ? (string)$P['success_chunk'] : '';

    if ($formChunk === '') { throw new Exception('Нужен параметр form_chunk'); }

    // Проверяем существование чанков
    $errors = array();
    $formChunkObj = $modx->getObject('modChunk', array('name' => $formChunk));
    if (!$formChunkObj) { $errors[] = 'Чанк формы не найден: ' . $formChunk; }

    if ($successChunk !== '') {
        $successObj = $modx->getObject('modChunk', array('name' => $successChunk));
        if (!$successObj) { $errors[] = 'Чанк успеха не найден: ' . $successChunk; }
    }

    if (!empty($errors)) {
        echo json_encode(array('ok' => false, 'action' => 'validate', 'errors' => $errors), JSON_UNESCAPED_UNICODE);
        return;
    }

    echo json_encode(array('ok' => true, 'action' => 'validate', 'form_chunk' => $formChunk, 'success_chunk' => $successChunk, 'rules' => $rules, 'hooks' => $hooks), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return;
}

echo json_encode(array('ok' => false, 'error' => 'Неизвестное действие: ' . $action), JSON_UNESCAPED_UNICODE);
