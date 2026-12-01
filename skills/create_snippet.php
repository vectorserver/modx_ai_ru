<?php
// Автор: vectorserver
// skills/create_snippet.php — СОЗДАНИЕ / ОБНОВЛЕНИЕ СНИППЕТОВ (modSnippet)
//
// ПРАВИЛО ПРОЕКТА:
//   1) Основной путь — штатный процессор element/snippet/create | element/snippet/update.
//      Процессор сам вызывает OnSnipFormSave и пишет snippet_create/snippet_update
//      в «Журнал системы управления» от имени API_USER.
//   2) Резервный путь (force_direct=1 или процессор недоступен) — прямой xPDO API
//      + ОБЯЗАТЕЛЬНЫЕ invokeEvent('OnSnipFormSave') и
//      $modx->logManagerAction('snippet_create|snippet_update', 'modSnippet', $id).
//
// ПАРАМЕТРЫ (POST поле "p", JSON) — два варианта:
//   1) один сниппет:  {"name":"mySnippet","content":"<?php ...","category":0}
//   2) несколько:     {"snippets":[{"name":"a","content":"..."},{"name":"b","content":"..."}]}
//   name / snippets[].name : обязательное имя сниппета
//   content / code         : PHP-код сниппета (без открывающего <?php по желанию)
//   description            : описание (необяз.)
//   category               : ID категории (int, default 0)
//   static / static_file    : статический сниппет (необяз.)
//   locked                 : 1/0 (default 0)
//   properties             : массив/JSON-строка свойств (необяз.)
//   dry_run                : 1 — без сохранения
//   force_direct           : 1 — принудительно проверить резервный путь (для отладки)
//
// ЗАПУСК:
//   curl.exe -s -X POST "<API_URL>" -H "X-Api-Token: <TOKEN>" -H "X-Api-User: <API_USER>" `
//     --data-urlencode "code@skills/create_snippet.php" `
//     --data-urlencode 'p={"name":"mySnippet","content":"return $modx->getOption(\"site_name\");"}'

$P = array();
if (isset($_POST['p'])) {
    $P = json_decode($_POST['p'], true);
    if (!is_array($P)) { throw new Exception('Некорректный JSON в параметре p: ' . json_last_error_msg()); }
}
$dry = !empty($P['dry_run']);
$forceDirect = !empty($P['force_direct']);

// ---- Правило проекта: процессор -> прямой API + событие + журнал ----
function sn_processor_exists($action) {
    $base = MODX_CORE_PATH . 'model/modx/processors/';
    $action = ltrim($action, '/');
    return is_file($base . $action . '.class.php') || is_file($base . $action . '.php');
}
function sn_run_processor($action, $data) {
    global $modx;
    $resp = $modx->runProcessor($action, $data);
    if (!$resp || $resp->isError()) {
        $msgs = array();
        if ($resp) {
            if ($resp->getMessage() !== '') { $msgs[] = $resp->getMessage(); }
            foreach ((array)$resp->getFieldErrors() as $fe) {
                $field = is_object($fe) ? (isset($fe->field) ? $fe->field : '') : (isset($fe['field']) ? $fe['field'] : '');
                $message = is_object($fe) ? (isset($fe->message) ? $fe->message : '') : (isset($fe['message']) ? $fe['message'] : '');
                if (!empty($message)) {
                    $msgs[] = (!empty($field) ? $field . ': ' : '') . $message;
                }
            }
        }
        throw new Exception('Процессор "' . $action . '" завершился ошибкой: ' . (implode('; ', $msgs) ?: 'без сообщения'));
    }
    return $resp;
}
function sn_log_manager($action, $classKey, $id) {
    global $modx;
    $uid = ($modx->user && $modx->user->get('id')) ? (int)$modx->user->get('id') : null;
    $modx->logManagerAction($action, $classKey, (int)$id, $uid);
}
function sn_props($v) {
    if ($v === null || $v === '') { return null; }
    if (is_array($v)) { return $v; }
    $j = json_decode((string)$v, true);
    return is_array($j) ? $j : null;
}

$snippets = array();
if (!empty($P['snippets']) && is_array($P['snippets'])) { $snippets = $P['snippets']; }
elseif (!empty($P['name'])) { $snippets = array($P); }
else { throw new Exception('Нужно передать name или массив snippets'); }

$report = array();
foreach ($snippets as $spec) {
    if (empty($spec['name'])) { $report[] = array('error' => 'Пустое имя сниппета'); continue; }
    $name = (string)$spec['name'];

    $snippet = $modx->getObject('modSnippet', array('name' => $name));
    $isNew = !$snippet;
    $content = array_key_exists('content', $spec)
        ? (string)$spec['content']
        : (array_key_exists('code', $spec)
            ? (string)$spec['code']
            : ($snippet ? (string)$snippet->getContent() : '')); // не затираем существующий сниппет
    $action = $isNew ? 'created' : 'updated';
    $verb = $isNew ? 'create' : 'update';
    $procAction = 'element/snippet/' . $verb;

    $fields = array('name' => $name);
    if (array_key_exists('description', $spec)) { $fields['description'] = (string)$spec['description']; }
    if (array_key_exists('category', $spec)) { $fields['category'] = (int)$spec['category']; }
    if (array_key_exists('static', $spec)) {
        $fields['static'] = (int)$spec['static'];
        $fields['static_file'] = isset($spec['static_file']) ? (string)$spec['static_file'] : '';
    }
    if (array_key_exists('locked', $spec)) { $fields['locked'] = (int)$spec['locked']; }
    // Процессор ждёт propdata, прямой путь — setProperties().
    $elementProps = null;
    if (array_key_exists('properties', $spec)) { $elementProps = sn_props($spec['properties']); }

    if ($dry) {
        $report[] = array(
            'dry_run' => true,
            'via' => 'processor-or-direct',
            'name' => $name,
            'action' => $action,
            'id' => $snippet ? (int)$snippet->get('id') : 0,
            'length' => strlen($content),
        );
        continue;
    }

    $via = 'processor';
    try {
        if (!$forceDirect && sn_processor_exists($procAction)) {
            $data = $fields;
            $data['snippet'] = $content;
            if ($elementProps !== null) { $data['propdata'] = $elementProps; }
            if (!$isNew) { $data['id'] = (int)$snippet->get('id'); }
            $response = sn_run_processor($procAction, $data);
            $saved = $response->getObject();
            $id = (is_array($saved) && isset($saved['id'])) ? (int)$saved['id'] : ($snippet ? (int)$snippet->get('id') : 0);
        } else {
            // ---- Резервный путь: прямой API + обязательные событие и журнал ----
            $via = 'direct';
            if ($isNew) {
                $snippet = $modx->newObject('modSnippet');
                $snippet->set('name', $name);
            }
            foreach ($fields as $k => $v) { $snippet->set($k, $v); }
            $snippet->setContent($content);
            if ($elementProps !== null) { $snippet->setProperties($elementProps); }
            if (!$snippet->save()) { throw new Exception('save() snippet failed'); }
            $id = (int)$snippet->get('id');

            $modx->invokeEvent('OnSnipFormSave', array(
                'mode'    => $isNew ? modSystemEvent::MODE_NEW : modSystemEvent::MODE_UPD,
                'id'      => $id,
                'snippet' => &$snippet,
            ));
            sn_log_manager($isNew ? 'snippet_create' : 'snippet_update', 'modSnippet', $id);
        }
        $report[] = array('name' => $name, 'via' => $via, 'action' => $action, 'id' => $id, 'length' => strlen($content));
    } catch (Throwable $e) {
        $report[] = array('error' => $e->getMessage(), 'name' => $name);
    }
}

if (!$dry) { $modx->cacheManager->refresh(); }
echo json_encode(array('ok' => !$dry, 'dry_run' => $dry, 'snippets' => $report), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
