<?php
// Автор: vectorserver
// skills/jevix.php — ОЧИСТКА HTML через Jevix
//
// Сниппет: Jevix — очистка HTML от опасных тегов и атрибутов.
// Без собственной БД: работает как сниппет-фильтр.
//
// ПАРАМЕТРЫ (POST поле "p", JSON):
//   action     : "clean" | "info" (default "info")
//   content    : HTML-контент для очистки (для clean)
//   config     : имя конфигурации (default "default")
//
// ЗАПУСК:
//   curl.exe -s -X POST "<API_URL>" -H "X-Api-Token: <TOKEN>" -H "X-Api-User: <API_USER>" `
//     --data-urlencode 'p={"action":"clean","content":"<script>alert(1)</script><p>Text</p>"}'

$P = array();
if (isset($_POST['p'])) {
    $P = json_decode($_POST['p'], true);
    if (!is_array($P)) { throw new Exception('Некорректный JSON в параметре p: ' . json_last_error_msg()); }
}
$action = isset($P['action']) ? (string)$P['action'] : 'info';

// ---- INFO ----
if ($action === 'info') {
    $snippet = $modx->getObject('modSnippet', array('name' => 'Jevix'));
    if (!$snippet) {
        echo json_encode(array('ok' => false, 'error' => 'Сниппет Jevix не найден'), JSON_UNESCAPED_UNICODE);
        return;
    }
    echo json_encode(array('ok' => true, 'action' => 'info', 'snippet' => array(
        'id' => (int)$snippet->get('id'),
        'name' => (string)$snippet->get('name'),
        'description' => (string)$snippet->get('description'),
    )), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return;
}

// ---- CLEAN ----
if ($action === 'clean') {
    $content = isset($P['content']) ? (string)$P['content'] : '';
    if ($content === '') { throw new Exception('Нужен параметр content'); }
    $config = isset($P['config']) ? (string)$P['config'] : 'default';

    // Jevix — это сниппет, вызываем напрямую
    $jevix = $modx->getService('jevix', 'Jevix');
    if (!$jevix) {
        echo json_encode(array('ok' => false, 'error' => 'Jevix service не найден'), JSON_UNESCAPED_UNICODE);
        return;
    }

    $cleaned = $jevix->parse($content);
    echo json_encode(array('ok' => true, 'action' => 'cleaned', 'config' => $config, 'original_length' => strlen($content), 'cleaned_length' => strlen($cleaned), 'cleaned' => $cleaned), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return;
}

echo json_encode(array('ok' => false, 'error' => 'Неизвестное действие: ' . $action), JSON_UNESCAPED_UNICODE);
