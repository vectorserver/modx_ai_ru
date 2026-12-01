<?php
// Автор: vectorserver
// skills/create_template.php — СОЗДАНИЕ / ОБНОВЛЕНИЕ ШАБЛОНА (modTemplate)
//
// ПРАВИЛО ПРОЕКТА:
//   1) Основной путь — штатный процессор element/template/create | element/template/update.
//      Процессор сам вызывает OnTempFormSave и пишет template_create/template_update
//      в «Журнал системы управления» от имени API_USER.
//   2) Резервный путь (force_direct=1 или процессор недоступен) — прямой xPDO API
//      + ОБЯЗАТЕЛЬНЫЕ invokeEvent('OnTempFormSave') и
//      $modx->logManagerAction('template_create|template_update', 'modTemplate', $id).
//
// Идемпотентно: по имени ищет существующий шаблон и обновляет его, дублей не создаёт.
//
// ПАРАМЕТРЫ (POST поле "p", JSON):
//   name        : обязательное имя шаблона (templatename)
//   content     : HTML-разметка шаблона (string). Если не задан и есть base_template — копируем его
//   base_template : ID существующего шаблона-донора (int, необяз.)
//   replace     : массив пар [{"search":"[[*content]]","replace":"..."}] — точечная правка content/base
//   description : описание (необяз.)
//   category    : ID категории (int, default 0)
//   static      : 1 — сделать шаблон статическим (необяз.)
//   static_file : путь к файлу для статического шаблона, напр. "tpl:site/page.twig" (только со static=1)
//   dry_run     : 1 — показать, что будет сделано, ничего не сохраняя
//   force_direct: 1 — принудительно проверить резервный путь (для отладки)
//
// ЗАПУСК:
//   curl.exe -s -X POST "<API_URL>" -H "X-Api-Token: <TOKEN>" -H "X-Api-User: <API_USER>" `
//     --data-urlencode "code@skills/create_template.php" `
//     --data-urlencode 'p={"name":"Страница заявки","category":2,"content":"<html>...</html>"}'

$P = array();
if (isset($_POST['p'])) {
    $P = json_decode($_POST['p'], true);
    if (!is_array($P)) { throw new Exception('Некорректный JSON в параметре p: ' . json_last_error_msg()); }
}
if (empty($P['name'])) { throw new Exception('Параметр name обязателен'); }

$dry = !empty($P['dry_run']);
$forceDirect = !empty($P['force_direct']);
$name = (string)$P['name'];

// ---- Правило проекта: процессор -> прямой API + событие + журнал ----
function ct_processor_exists($action) {
    $base = MODX_CORE_PATH . 'model/modx/processors/';
    $action = ltrim($action, '/');
    return is_file($base . $action . '.class.php') || is_file($base . $action . '.php');
}
function ct_run_processor($action, $data) {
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
function ct_log_manager($action, $classKey, $id) {
    global $modx;
    $uid = ($modx->user && $modx->user->get('id')) ? (int)$modx->user->get('id') : null;
    $modx->logManagerAction($action, $classKey, (int)$id, $uid);
}

$tpl = $modx->getObject('modTemplate', array('templatename' => $name));
$isNew = !$tpl;
$action = $isNew ? 'created' : 'updated';
$id = $tpl ? (int)$tpl->get('id') : 0;
$verb = $isNew ? 'create' : 'update';
$procAction = 'element/template/' . $verb;

$content = array_key_exists('content', $P) ? (string)$P['content'] : null;
if ($content === null && !empty($P['base_template'])) {
    $base = $modx->getObject('modTemplate', (int)$P['base_template']);
    if (!$base) { throw new Exception('base_template #' . (int)$P['base_template'] . ' не найден'); }
    $content = $base->getContent();
}
// При обновлении без content/base_template сохраняем текущее содержимое, а не затираем его.
if ($content === null) { $content = $tpl ? (string)$tpl->getContent() : ''; }

if (!empty($P['replace']) && is_array($P['replace'])) {
    foreach ($P['replace'] as $pair) {
        if (!isset($pair['search'])) { continue; }
        $search = (string)$pair['search'];
        $target = isset($pair['replace']) ? (string)$pair['replace'] : '';
        if (strpos($content, $search) === false) { throw new Exception('В содержимом не найдено для замены: ' . $search); }
        $content = str_replace($search, $target, $content);
    }
}

$fields = array('templatename' => $name);
if (array_key_exists('description', $P)) { $fields['description'] = (string)$P['description']; }
if (array_key_exists('category', $P)) { $fields['category'] = (int)$P['category']; }
if (array_key_exists('static', $P)) {
    $fields['static'] = (int)$P['static'];
    $fields['static_file'] = isset($P['static_file']) ? (string)$P['static_file'] : '';
}

if ($dry) {
    echo json_encode(array(
        'dry_run' => true,
        'via' => 'processor-or-direct',
        'action' => $action,
        'name' => $name,
        'id' => $id,
        'content_length' => strlen($content),
    ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return;
}

$via = 'processor';
if (!$forceDirect && ct_processor_exists($procAction)) {
    $data = $fields;
    $data['content'] = $content;
    if (!$isNew) { $data['id'] = $id; }
    $response = ct_run_processor($procAction, $data);
    $saved = $response->getObject();
    $id = (is_array($saved) && isset($saved['id'])) ? (int)$saved['id'] : $id;
} else {
    // ---- Резервный путь: прямой API + обязательные событие и журнал ----
    $via = 'direct';
    if ($isNew) {
        $tpl = $modx->newObject('modTemplate');
        $tpl->set('templatename', $name);
    }
    foreach ($fields as $k => $v) { $tpl->set($k, $v); }
    $tpl->setContent($content);
    if (!$tpl->save()) {
        $errs = ($modx->error && method_exists($modx->error, 'getErrors')) ? $modx->error->getErrors(true) : array();
        throw new Exception('Не удалось сохранить шаблон: ' . print_r($errs, true));
    }
    $id = (int)$tpl->get('id');

    $modx->invokeEvent('OnTempFormSave', array(
        'mode'     => $isNew ? modSystemEvent::MODE_NEW : modSystemEvent::MODE_UPD,
        'id'       => $id,
        'template' => &$tpl,
    ));
    ct_log_manager($isNew ? 'template_create' : 'template_update', 'modTemplate', $id);
}

$tpl = $modx->getObject('modTemplate', $id);
$modx->cacheManager->refresh();
echo json_encode(array(
    'ok' => true,
    'via' => $via,
    'action' => $action,
    'id' => $id,
    'name' => $name,
    'content_length' => strlen($content),
    'used_by_resources' => $modx->getCount('modResource', array('template' => $id)),
), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
