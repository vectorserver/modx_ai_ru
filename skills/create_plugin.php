<?php
// Автор: vectorserver
// skills/create_plugin.php — СОЗДАНИЕ / ОБНОВЛЕНИЕ ПЛАГИНОВ (modPlugin) И ИХ СОБЫТИЙ
//
// ПРАВИЛО ПРОЕКТА:
//   1) Основной путь — штатный процессор element/plugin/create | element/plugin/update.
//      Процессор сам вызывает OnPluginFormSave, сохраняет подписки modPluginEvent
//      и пишет plugin_create/plugin_update в «Журнал системы управления»
//      от имени API_USER.
//   2) Резервный путь (force_direct=1 или процессор недоступен) — прямой xPDO API
//      + ОБЯЗАТЕЛЬНЫЕ invokeEvent('OnPluginFormSave') и
//      $modx->logManagerAction('plugin_create|plugin_update', 'modPlugin', $id).
//
// ПАРАМЕТРЫ (POST поле "p", JSON) — два варианта:
//   1) один плагин:  {"name":"myPlugin","content":"...","events":["OnDocFormSave"]}
//   2) несколько:    {"plugins":[{"name":"a","content":"..."}]}
//   name / plugins[].name : обязательное имя плагина
//   content / code        : PHP-код плагина
//   events                : массив/CSV имён событий; если передан — список синхронизируется точно
//   description           : описание (необяз.)
//   category              : ID категории (int, default 0)
//   disabled              : 1 — отключить плагин (default 0)
//   locked                : 1/0 (default 0)
//   properties            : массив/JSON-строка свойств (необяз.)
//   dry_run               : 1 — без сохранения
//   force_direct          : 1 — принудительно проверить резервный путь (для отладки)
//
// ЗАПУСК:
//   curl.exe -s -X POST "<API_URL>" -H "X-Api-Token: <TOKEN>" -H "X-Api-User: <API_USER>" `
//     --data-urlencode "code@skills/create_plugin.php" `
//     --data-urlencode 'p={"name":"myPlugin","content":"...","events":["OnDocFormSave"]}'

$P = array();
if (isset($_POST['p'])) {
    $P = json_decode($_POST['p'], true);
    if (!is_array($P)) { throw new Exception('Некорректный JSON в параметре p: ' . json_last_error_msg()); }
}
$dry = !empty($P['dry_run']);
$forceDirect = !empty($P['force_direct']);

// ---- Правило проекта: процессор -> прямой API + событие + журнал ----
function pl_processor_exists($action) {
    $base = MODX_CORE_PATH . 'model/modx/processors/';
    $action = ltrim($action, '/');
    return is_file($base . $action . '.class.php') || is_file($base . $action . '.php');
}
function pl_run_processor($action, $data) {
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
function pl_log_manager($action, $classKey, $id) {
    global $modx;
    $uid = ($modx->user && $modx->user->get('id')) ? (int)$modx->user->get('id') : null;
    $modx->logManagerAction($action, $classKey, (int)$id, $uid);
}
function pl_list($v) {
    if ($v === null) { return null; }
    if (is_array($v)) { return array_values($v); }
    $v = trim((string)$v);
    if ($v === '') { return array(); }
    $j = json_decode($v, true);
    if (is_array($j)) { return array_values($j); }
    return array_map('trim', explode(',', $v));
}
function pl_props($v) {
    if ($v === null || $v === '') { return null; }
    if (is_array($v)) { return $v; }
    $j = json_decode((string)$v, true);
    return is_array($j) ? $j : null;
}
// Точная синхронизация подписок плагина (idempotent).
function pl_sync_events($pluginId, $events) {
    global $modx;
    $events = array_values(array_unique(array_filter(array_map('trim', (array)$events), 'strlen')));
    $existing = $modx->getCollection('modPluginEvent', array('pluginid' => (int)$pluginId));
    $have = array();
    foreach ($existing as $pe) { $have[(string)$pe->get('event')] = $pe; }

    $added = array();
    foreach ($events as $eventName) {
        if (isset($have[$eventName])) { continue; }
        $pe = $modx->newObject('modPluginEvent');
        $pe->set('pluginid', (int)$pluginId);
        $pe->set('event', $eventName);
        $pe->set('priority', 0);
        if ($pe->save()) { $added[] = $eventName; }
    }
    $removed = array();
    foreach ($have as $eventName => $pe) {
        if (!in_array($eventName, $events, true)) {
            $pe->remove();
            $removed[] = $eventName;
        }
    }
    return array('added' => $added, 'removed' => $removed, 'active' => $events);
}

$plugins = array();
if (!empty($P['plugins']) && is_array($P['plugins'])) { $plugins = $P['plugins']; }
elseif (!empty($P['name'])) { $plugins = array($P); }
else { throw new Exception('Нужно передать name или массив plugins'); }

$report = array();
foreach ($plugins as $spec) {
    if (empty($spec['name'])) { $report[] = array('error' => 'Пустое имя плагина'); continue; }
    $name = (string)$spec['name'];

    $plugin = $modx->getObject('modPlugin', array('name' => $name));
    $isNew = !$plugin;
    $content = array_key_exists('content', $spec)
        ? (string)$spec['content']
        : (array_key_exists('code', $spec)
            ? (string)$spec['code']
            : ($plugin ? (string)$plugin->getContent() : '')); // не затираем существующий плагин
    $action = $isNew ? 'created' : 'updated';
    $verb = $isNew ? 'create' : 'update';
    $procAction = 'element/plugin/' . $verb;

    $fields = array('name' => $name);
    if (array_key_exists('description', $spec)) { $fields['description'] = (string)$spec['description']; }
    if (array_key_exists('category', $spec)) { $fields['category'] = (int)$spec['category']; }
    if (array_key_exists('disabled', $spec)) { $fields['disabled'] = (int)$spec['disabled']; }
    if (array_key_exists('locked', $spec)) { $fields['locked'] = (int)$spec['locked']; }
    // Процессор ждёт propdata, прямой путь — setProperties().
    $elementProps = null;
    if (array_key_exists('properties', $spec)) { $elementProps = pl_props($spec['properties']); }

    $events = array_key_exists('events', $spec) ? pl_list($spec['events']) : null;
    if ($events !== null) { $events = array_values(array_unique(array_filter(array_map('trim', $events), 'strlen'))); }

    if ($dry) {
        $report[] = array(
            'dry_run' => true,
            'via' => 'processor-or-direct',
            'name' => $name,
            'action' => $action,
            'id' => $plugin ? (int)$plugin->get('id') : 0,
            'length' => strlen($content),
            'events' => $events,
        );
        continue;
    }

    $via = 'processor';
    try {
        if (!$forceDirect && pl_processor_exists($procAction)) {
            $data = $fields;
            $data['plugincode'] = $content;
            if ($elementProps !== null) { $data['propdata'] = $elementProps; }
            if ($events !== null) { $data['events'] = $events; }
            if (!$isNew) { $data['id'] = (int)$plugin->get('id'); }
            $response = pl_run_processor($procAction, $data);
            $saved = $response->getObject();
            $id = (is_array($saved) && isset($saved['id'])) ? (int)$saved['id'] : ($plugin ? (int)$plugin->get('id') : 0);

            // Страховка: если процессор не сохранил подписки — синхронизируем.
            $synced = $events !== null ? pl_sync_events($id, $events) : null;
        } else {
            // ---- Резервный путь: прямой API + обязательные событие и журнал ----
            $via = 'direct';
            if ($isNew) {
                $plugin = $modx->newObject('modPlugin');
                $plugin->set('name', $name);
            }
            foreach ($fields as $k => $v) { $plugin->set($k, $v); }
            $plugin->setContent($content);
            if ($elementProps !== null) { $plugin->setProperties($elementProps); }
            if (!$plugin->save()) { throw new Exception('save() plugin failed'); }
            $id = (int)$plugin->get('id');

            // Сначала подписки, затем событие — как в штатном процессоре.
            $synced = $events !== null ? pl_sync_events($id, $events) : null;

            $modx->invokeEvent('OnPluginFormSave', array(
                'mode'   => $isNew ? modSystemEvent::MODE_NEW : modSystemEvent::MODE_UPD,
                'id'     => $id,
                'plugin' => &$plugin,
            ));
            pl_log_manager($isNew ? 'plugin_create' : 'plugin_update', 'modPlugin', $id);
        }

        $report[] = array(
            'name' => $name,
            'via' => $via,
            'action' => $action,
            'id' => $id,
            'length' => strlen($content),
            'events' => $synced,
        );
    } catch (Throwable $e) {
        $report[] = array('error' => $e->getMessage(), 'name' => $name);
    }
}

if (!$dry) { $modx->cacheManager->refresh(); }
echo json_encode(array('ok' => !$dry, 'dry_run' => $dry, 'plugins' => $report), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
