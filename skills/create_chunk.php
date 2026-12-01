<?php
// Автор: vectorserver
// skills/create_chunk.php — СОЗДАНИЕ / ОБНОВЛЕНИЕ ЧАНКОВ (modChunk)
//
// ПРАВИЛО ПРОЕКТА:
//   1) Основной путь — штатный процессор element/chunk/create | element/chunk/update.
//      Процессор сам вызывает OnChunkFormSave и пишет chunk_create/chunk_update
//      в «Журнал системы управления» от имени API_USER.
//   2) Резервный путь (force_direct=1 или процессор недоступен) — прямой xPDO API
//      + ОБЯЗАТЕЛЬНЫЕ invokeEvent('OnChunkFormSave') и
//      $modx->logManagerAction('chunk_create|chunk_update', 'modChunk', $id).
//
// Идемпотентно, умеет пакетом создать несколько чанков за один запрос.
//
// ПАРАМЕТРЫ (POST поле "p", JSON) — два варианта:
//   1) один чанк:  {"name":"tpl.orderForm","content":"...","category":0}
//   2) несколько:  {"chunks":[{"name":"a","content":"..."},{"name":"b","content":"...","category":5}]}
//   name / chunks[].name : обязательное имя чанка
//   content / chunks[].content : тело чанка (строка, MODX-теги или Fenom)
//   category / chunks[].category : ID категории (default 0)
//   description : необязательное описание
//   static / static_file : статический чанк (необяз.)
//   dry_run : 1 — без сохранения
//   force_direct : 1 — принудительно проверить резервный путь (для отладки)
//
// ЗАПУСК:
//   curl.exe -s -X POST "<API_URL>" -H "X-Api-Token: <TOKEN>" -H "X-Api-User: <API_USER>" `
//     --data-urlencode "code@skills/create_chunk.php" `
//     --data-urlencode 'p={"chunks":[{"name":"tpl.orderForm","content":"<form>...</form>"}]}'

$P = array();
if (isset($_POST['p'])) {
    $P = json_decode($_POST['p'], true);
    if (!is_array($P)) { throw new Exception('Некорректный JSON в параметре p: ' . json_last_error_msg()); }
}
$dry = !empty($P['dry_run']);
$forceDirect = !empty($P['force_direct']);

// ---- Правило проекта: процессор -> прямой API + событие + журнал ----
function cc_processor_exists($action) {
    $base = MODX_CORE_PATH . 'model/modx/processors/';
    $action = ltrim($action, '/');
    return is_file($base . $action . '.class.php') || is_file($base . $action . '.php');
}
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
                if (!empty($message)) {
                    $msgs[] = (!empty($field) ? $field . ': ' : '') . $message;
                }
            }
        }
        throw new Exception('Процессор "' . $action . '" завершился ошибкой: ' . (implode('; ', $msgs) ?: 'без сообщения'));
    }
    return $resp;
}
function cc_log_manager($action, $classKey, $id) {
    global $modx;
    $uid = ($modx->user && $modx->user->get('id')) ? (int)$modx->user->get('id') : null;
    $modx->logManagerAction($action, $classKey, (int)$id, $uid);
}

$chunks = array();
if (!empty($P['chunks']) && is_array($P['chunks'])) { $chunks = $P['chunks']; }
elseif (!empty($P['name'])) { $chunks = array($P); }
else { throw new Exception('Нужно передать name или массив chunks'); }

$report = array();
foreach ($chunks as $spec) {
    if (empty($spec['name'])) { $report[] = array('error' => 'Пустое имя чанка', 'spec' => $spec); continue; }
    $name = (string)$spec['name'];

    $chunk = $modx->getObject('modChunk', array('name' => $name));
    $isNew = !$chunk;
    $content = array_key_exists('content', $spec)
        ? (string)$spec['content']
        : ($chunk ? (string)$chunk->getContent() : ''); // не затираем существующий чанк
    $action = $isNew ? 'created' : 'updated';
    $verb = $isNew ? 'create' : 'update';
    $procAction = 'element/chunk/' . $verb;

    $fields = array('name' => $name);
    if (array_key_exists('category', $spec)) { $fields['category'] = (int)$spec['category']; }
    if (array_key_exists('description', $spec)) { $fields['description'] = (string)$spec['description']; }
    if (array_key_exists('static', $spec)) {
        $fields['static'] = (int)$spec['static'];
        $fields['static_file'] = isset($spec['static_file']) ? (string)$spec['static_file'] : '';
    }

    if ($dry) {
        $report[] = array(
            'dry_run' => true,
            'via' => 'processor-or-direct',
            'name' => $name,
            'action' => $action,
            'id' => $chunk ? (int)$chunk->get('id') : 0,
            'length' => strlen($content),
        );
        continue;
    }

    $via = 'processor';
    try {
        if (!$forceDirect && cc_processor_exists($procAction)) {
            $data = $fields;
            $data['content'] = $content;
            if (!$isNew) { $data['id'] = (int)$chunk->get('id'); }
            $response = cc_run_processor($procAction, $data);
            $saved = $response->getObject();
            $id = (is_array($saved) && isset($saved['id'])) ? (int)$saved['id'] : ($chunk ? (int)$chunk->get('id') : 0);
        } else {
            // ---- Резервный путь: прямой API + обязательные событие и журнал ----
            $via = 'direct';
            if ($isNew) {
                $chunk = $modx->newObject('modChunk');
                $chunk->set('name', $name);
            }
            foreach ($fields as $k => $v) { $chunk->set($k, $v); }
            $chunk->setContent($content);
            if (!$chunk->save()) { throw new Exception('save() failed'); }
            $id = (int)$chunk->get('id');

            $modx->invokeEvent('OnChunkFormSave', array(
                'mode'  => $isNew ? modSystemEvent::MODE_NEW : modSystemEvent::MODE_UPD,
                'id'    => $id,
                'chunk' => &$chunk,
            ));
            cc_log_manager($isNew ? 'chunk_create' : 'chunk_update', 'modChunk', $id);
        }
        $report[] = array('name' => $name, 'via' => $via, 'action' => $action, 'id' => $id, 'length' => strlen($content));
    } catch (Throwable $e) {
        $report[] = array('error' => $e->getMessage(), 'name' => $name);
    }
}

if (!$dry) { $modx->cacheManager->refresh(); }
echo json_encode(array('ok' => !$dry, 'dry_run' => $dry, 'chunks' => $report), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
