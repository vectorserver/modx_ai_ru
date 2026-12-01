<?php
// Автор: vectorserver
// skills/create_static_elements.php — создание/обновление СТАТИЧЕСКИХ шаблонов/чанков/сниппетов
// из файлов на диске через штатные процессоры MODX.
//
// ПАРАМЕТРЫ (POST поле p, JSON):
//   items : массив объектов
//     type   : template | chunk | snippet
//     name   : имя элемента (templatename / name)
//     file   : абсолютный путь к файлу (рекомендуется) или относительный
//     static : 1 (по умолчанию) — статический элемент
//     description, category : необязательно
//   dry_run : 1 — только проверить файлы, ничего не сохранять
//
// ВАЖНО:
//   - Для статического элемента static_file должен указывать на существующий файл.
//     Если путь относительный, MODX ищет его от element_static_path (core/components),
//     поэтому надёжнее передавать абсолютный путь.
//   - CSS внутри Fenom-шаблонов оборачивать в {ignore}...{/ignore}, иначе
//     конструкции вида :root{--bg:...} ломают Fenom.
//
// ЗАПУСК:
//   curl.exe -s -X POST $API_URL -H "X-Api-Token: $T" -H "X-Api-User: $U" `
//     --data-urlencode "code@skills/create_static_elements.php" --data-urlencode "p@-" -o request.json

$P = array();
if (isset($_POST['p'])) {
    $P = json_decode($_POST['p'], true);
    if (!is_array($P)) { throw new Exception('Некорректный JSON в параметре p: ' . json_last_error_msg()); }
}
$items = isset($P['items']) && is_array($P['items']) ? $P['items'] : array();
$dry = !empty($P['dry_run']);
if (empty($items)) { throw new Exception('Нужно передать items[]'); }

function cse_meta($type) {
    $map = array(
        'template' => array('class' => 'modTemplate', 'field' => 'templatename', 'proc' => 'element/template'),
        'chunk'    => array('class' => 'modChunk', 'field' => 'name', 'proc' => 'element/chunk'),
        'snippet'  => array('class' => 'modSnippet', 'field' => 'name', 'proc' => 'element/snippet'),
    );
    return isset($map[$type]) ? $map[$type] : null;
}

$report = array();
foreach ($items as $it) {
    if (!is_array($it) || empty($it['type']) || empty($it['name']) || empty($it['file'])) {
        $report[] = array('error' => 'Нужны type, name, file');
        continue;
    }
    $meta = cse_meta($it['type']);
    if (!$meta) { $report[] = array('name' => $it['name'], 'error' => 'Неизвестный type: ' . $it['type']); continue; }

    $file = (string)$it['file'];
    if (!is_file($file)) { $report[] = array('name' => $it['name'], 'error' => 'Файл не найден: ' . $file); continue; }
    $content = file_get_contents($file);
    if ($content === false) { $report[] = array('name' => $it['name'], 'error' => 'Не удалось прочитать: ' . $file); continue; }

    $obj = $modx->getObject($meta['class'], array($meta['field'] => $it['name']));
    $isNew = !$obj;
    $data = array(
        $meta['field'] => (string)$it['name'],
        'content' => $content,
        'static' => isset($it['static']) ? (int)$it['static'] : 1,
        'static_file' => $file,
    );
    if (isset($it['description'])) { $data['description'] = (string)$it['description']; }
    if (isset($it['category'])) { $data['category'] = (int)$it['category']; }
    if (!$isNew) { $data['id'] = (int)$obj->get('id'); }

    if ($dry) {
        $report[] = array('dry_run' => true, 'name' => $it['name'], 'type' => $it['type'], 'action' => $isNew ? 'create' : 'update', 'file' => $file, 'len' => strlen($content));
        continue;
    }

    $resp = $modx->runProcessor($meta['proc'] . '/' . ($isNew ? 'create' : 'update'), $data);
    if (!$resp || $resp->isError()) {
        $report[] = array('name' => $it['name'], 'type' => $it['type'], 'error' => ($resp ? $resp->getMessage() : 'нет ответа'), 'fields' => ($resp ? $resp->getFieldErrors() : array()));
        continue;
    }
    $saved = $resp->getObject();
    $id = is_array($saved) && isset($saved['id']) ? (int)$saved['id'] : ($isNew ? 0 : (int)$obj->get('id'));
    $report[] = array('name' => $it['name'], 'type' => $it['type'], 'action' => $isNew ? 'created' : 'updated', 'id' => $id, 'file' => $file, 'len' => strlen($content));
}
if (!$dry) { $modx->cacheManager->refresh(); }
echo json_encode(array('ok' => !$dry, 'dry_run' => $dry, 'items' => $report), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
