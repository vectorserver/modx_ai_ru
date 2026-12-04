<?php
// Автор: vectorserver
// skills/create_tv.php — СОЗДАНИЕ / ОБНОВЛЕНИЕ TV + ПРИВЯЗКА К ШАБЛОНАМ
//
// ПРАВИЛО ПРОЕКТА:
//   1) Основной путь — штатный процессор element/tv/create | element/tv/update.
//      Процессор сам вызывает OnTVFormSave, привязывает TV к шаблонам и пишет
//      tv_create/tv_update в «Журнал системы управления» от имени API_USER.
//   2) Резервный путь (force_direct=1 или процессор недоступен) — прямой xPDO API
//      + ОБЯЗАТЕЛЬНЫЕ invokeEvent('OnTVFormSave') и
//      $modx->logManagerAction('tv_create|tv_update', 'modTemplateVar', $id).
//
// Идемпотентно; привязка через modTemplateVarTemplate (обязательное правило проекта).
//
// ПАРАМЕТРЫ (POST поле "p", JSON):
//   tvs : массив описаний TV-полей, либо одно поле верхним уровнем ({"name":"form_title",...})
//     name        : машинное имя TV (обязательно, латиница/цифры/подчёркивание)
//     caption     : подпись в админке (default = name)
//     type        : text | textarea | number | checkbox | url | email | image | select | migx | hidden | date ...
//                   (default "text"; это одновременно input- и display-тип, как в 2.x)
//     default_text: значение по умолчанию (строка; для checkbox — "1"/""; для select — через ||)
//     elements    : строка вариантов для select/radio/checkbox "Текст==Значение||..." (необяз.)
//     description : подсказка в админке (необяз.)
//     category    : ID категории (int, default 0)
//     templates   : массив ID шаблонов для привязки, CSV, либо "*" — привязать ко всем шаблонам
//     properties  : массив/JSON-строка свойств TV (необяз., напр. {"rows":5})
//   dry_run : 1 — без сохранения
//   force_direct : 1 — принудительно проверить резервный путь (для отладки)
//
// ЗАПУСК:
//   curl.exe -s -X POST "<API_URL>" -H "X-Api-Token: <TOKEN>" -H "X-Api-User: <API_USER>" `
//     --data-urlencode "code@skills/create_tv.php" `
//     --data-urlencode 'p={"tvs":[{"name":"form_email_to","caption":"Куда слать","type":"text","default_text":"info@site.ru","templates":[37]}]}'

$P = array();
if (isset($_POST['p'])) {
    $P = json_decode($_POST['p'], true);
    if (!is_array($P)) { throw new Exception('Некорректный JSON в параметре p: ' . json_last_error_msg()); }
}
$dry = !empty($P['dry_run']);
$forceDirect = !empty($P['force_direct']);

// ---- Правило проекта: процессор -> прямой API + событие + журнал ----
function tv_processor_exists($action) {
    $base = MODX_CORE_PATH . 'model/modx/processors/';
    $action = ltrim($action, '/');
    return is_file($base . $action . '.class.php') || is_file($base . $action . '.php');
}
function tv_run_processor($action, $data) {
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
function tv_log_manager($action, $classKey, $id) {
    global $modx;
    $uid = ($modx->user && $modx->user->get('id')) ? (int)$modx->user->get('id') : null;
    $modx->logManagerAction($action, $classKey, (int)$id, $uid);
}
function tv_list($v) {
    if ($v === null) { return array(); }
    if (is_array($v)) { return array_values($v); }
    $v = trim((string)$v);
    if ($v === '') { return array(); }
    $j = json_decode($v, true);
    if (is_array($j)) { return array_values($j); }
    return array_map('trim', explode(',', $v));
}
function tv_props($v) {
    if ($v === null || $v === '') { return null; }
    if (is_array($v)) { return $v; }
    $j = json_decode((string)$v, true);
    return is_array($j) ? $j : null;
}
function tv_rows_templates() {
    global $modx;
    $rows = $modx->query('SELECT id FROM ' . $modx->getTableName('modTemplate'));
    return $rows ? $rows->fetchAll(PDO::FETCH_ASSOC) : array();
}
function tv_link_templates($tvId, $templateIds) {
    global $modx;
    $linked = array();
    foreach ((array)$templateIds as $tid) {
        $tid = (int)$tid;
        if (!$tid) { continue; }
        $link = $modx->getObject('modTemplateVarTemplate', array('tmplvarid' => $tvId, 'templateid' => $tid));
        if (!$link) {
            $link = $modx->newObject('modTemplateVarTemplate');
            $link->set('tmplvarid', $tvId);
            $link->set('templateid', $tid);
            $link->set('rank', 0);
            if (!$link->save()) { continue; }
        }
        $linked[] = $tid;
    }
    return $linked;
}

$tvs = array();
if (!empty($P['tvs']) && is_array($P['tvs'])) { $tvs = $P['tvs']; }
elseif (!empty($P['name'])) { $tvs = array($P); }
else { throw new Exception('Нужно передать name или массив tvs'); }

// ВСЕ шаблоны (getTableName уже возвращает имя в backticks — не оборачивать повторно).
$allTemplates = array();
foreach (tv_rows_templates() as $r) { $allTemplates[] = (int)$r['id']; }

$report = array();
foreach ($tvs as $spec) {
    if (empty($spec['name'])) { $report[] = array('error' => 'Пустое имя TV'); continue; }
    $name = (string)$spec['name'];
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $name)) { $report[] = array('error' => 'Недопустимое машинное имя TV', 'name' => $name); continue; }
    $tv = $modx->getObject('modTemplateVar', array('name' => $name));
    $isNew = !$tv;
    $action = $isNew ? 'created' : 'updated';
    $verb = $isNew ? 'create' : 'update';
    $procAction = 'element/tv/' . $verb;

    // При обновлении берём текущие значения, чтобы не затереть не переданные поля.
    $inputProps = null;
    $outputProps = null;
    if ($isNew) {
        $fields = array(
            'name'         => $name,
            'caption'      => $name,
            'type'         => 'text',
            'display'      => 'text',
            'default_text' => '',
            'locked'       => 0,
            'enabled'      => 1,
        );
    } else {
        $fields = array(
            'name'         => $name,
            'caption'      => (string)$tv->get('caption'),
            'type'         => (string)$tv->get('type'),
            'display'      => (string)$tv->get('display'),
            'default_text' => (string)$tv->get('default_text'),
            'elements'     => (string)$tv->get('elements'),
            'description'  => (string)$tv->get('description'),
            'category'     => (int)$tv->get('category'),
            'locked'       => (int)$tv->get('locked'),
            'enabled'      => (int)$tv->get('enabled'),
        );
        $existingIn = $tv->get('input_properties');
        $existingOut = $tv->get('output_properties');
        if (is_array($existingIn)) { $inputProps = $existingIn; }
        if (is_array($existingOut)) { $outputProps = $existingOut; }
    }

    if (array_key_exists('caption', $spec)) { $fields['caption'] = (string)$spec['caption']; }
    if (array_key_exists('type', $spec)) {
        $fields['type'] = (string)$spec['type'];
        $fields['display'] = (string)$spec['type'];
    }
    if (array_key_exists('default_text', $spec)) { $fields['default_text'] = (string)$spec['default_text']; }
    if (array_key_exists('elements', $spec)) { $fields['elements'] = (string)$spec['elements']; }
    if (array_key_exists('description', $spec)) { $fields['description'] = (string)$spec['description']; }
    if (array_key_exists('category', $spec)) { $fields['category'] = (int)$spec['category']; }
    if (array_key_exists('locked', $spec)) { $fields['locked'] = (int)$spec['locked']; }
    if (array_key_exists('enabled', $spec)) { $fields['enabled'] = (int)$spec['enabled']; }

    // Свойства TV: процессор ждёт inopt_* / prop_*, прямой путь — поля input/output_properties.
    if (array_key_exists('properties', $spec)) {
        $props = tv_props($spec['properties']);
        if ($props !== null) { $inputProps = $props; }
    }
    if (array_key_exists('input_properties', $spec)) {
        $props = tv_props($spec['input_properties']);
        if ($props !== null) { $inputProps = $props; }
    }
    if (array_key_exists('output_properties', $spec)) {
        $props = tv_props($spec['output_properties']);
        if ($props !== null) { $outputProps = $props; }
    }

    $type = $fields['type'];

    $tplIds = null;
    if (array_key_exists('templates', $spec)) {
        $tplIds = tv_list($spec['templates']);
        if (!is_array($spec['templates']) && trim((string)$spec['templates']) === '*') { $tplIds = $allTemplates; }
        $tplIds = array_values(array_unique(array_map('intval', $tplIds)));
    }

    if ($dry) {
        $report[] = array(
            'dry_run' => true,
            'via' => 'processor-or-direct',
            'name' => $name,
            'action' => $action,
            'id' => $tv ? (int)$tv->get('id') : 0,
            'type' => $type,
            'templates' => $tplIds === null ? null : $tplIds,
        );
        continue;
    }

    $via = 'processor';
    try {
        if (!$forceDirect && tv_processor_exists($procAction)) {
            $data = $fields;
            if (!$isNew) { $data['id'] = (int)$tv->get('id'); }
            if ($tplIds !== null) { $data['templates'] = $tplIds; }
            if ($inputProps !== null) {
                foreach ($inputProps as $pk => $pv) { $data['inopt_' . $pk] = $pv; }
            }
            if ($outputProps !== null) {
                foreach ($outputProps as $pk => $pv) { $data['prop_' . $pk] = $pv; }
            }
            $response = tv_run_processor($procAction, $data);
            $saved = $response->getObject();
            $id = (is_array($saved) && isset($saved['id'])) ? (int)$saved['id'] : ($tv ? (int)$tv->get('id') : 0);
        } else {
            // ---- Резервный путь: прямой API + обязательные событие и журнал ----
            $via = 'direct';
            if ($isNew) {
                $tv = $modx->newObject('modTemplateVar');
                $tv->set('name', $name);
            }
            foreach ($fields as $k => $v) { $tv->set($k, $v); }
            if ($inputProps !== null) { $tv->set('input_properties', $inputProps); }
            if ($outputProps !== null) { $tv->set('output_properties', $outputProps); }
            if (!$tv->save()) { throw new Exception('save() TV failed'); }
            $id = (int)$tv->get('id');

            $modx->invokeEvent('OnTVFormSave', array(
                'mode' => $isNew ? modSystemEvent::MODE_NEW : modSystemEvent::MODE_UPD,
                'id'   => $id,
                'tv'   => &$tv,
            ));
            tv_log_manager($isNew ? 'tv_create' : 'tv_update', 'modTemplateVar', $id);
        }

        // Идемпотентно проверяем/создаём привязки (страховка, если процессор их не сделал).
        $linked = $tplIds !== null ? tv_link_templates($id, $tplIds) : array();
        $report[] = array(
            'name' => $name,
            'via' => $via,
            'action' => $action,
            'id' => $id,
            'type' => $type,
            'templates' => $linked,
        );
    } catch (Throwable $e) {
        $report[] = array('error' => $e->getMessage(), 'name' => $name);
    }
}

if (!$dry) { $modx->cacheManager->refresh(); }
echo json_encode(array('ok' => !$dry, 'dry_run' => $dry, 'tvs' => $report), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
