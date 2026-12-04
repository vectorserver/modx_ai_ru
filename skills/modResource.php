<?php
// Автор: vectorserver
// skills/create_resource.php — СОЗДАНИЕ / ОБНОВЛЕНИЕ ДОКУМЕНТА (modResource)
//
// ПРАВИЛО ПРОЕКТА:
//   1) Основной путь — штатный процессор resource/create | resource/update.
//      Он сам валидирует данные, вызывает OnBeforeDocFormSave/OnDocFormSave
//      и пишет resource_create/resource_update в «Журнал системы управления»
//      от имени активного API_USER (заголовок X-Api-User).
//   2) Резервный путь (force_direct=1 или процессор недоступен) — прямой xPDO API
//      + ОБЯЗАТЕЛЬНЫЕ invokeEvent('OnDocFormSave') и
//      $modx->logManagerAction('resource_create|resource_update', 'modResource', $id).
//
// Идемпотентно: ищем по id, иначе по alias+parent, иначе создаём.
// Заполняем SEO-поля, транслитерируем alias, ставим TV через tv{id} (процессор),
// в конце сбрасываем кэш.
//
// ПАРАМЕТРЫ (POST поле "p", JSON):
//   pagetitle   : обязательный заголовок
//   id          : явный ID существующего ресурса для правки (необяз.)
//   parent      : ID родителя (default 0)
//   template    : ID шаблона (default 0 = унаследованный/пустой)
//   content     : HTML-контент без <html>/<head>/<body> (необяз.)
//   intro       : intro_text (необяз.)
//   alias       : URL-псевдоним; если пусто — транслит из pagetitle
//   longtitle, description, keywords : SEO (необяз.)
//   published   : 1/0 (default 1)
//   hide_menu   : 1/0 (default 0)
//   menuindex   : int (необяз.)
//   searchable, cacheable : 1/0 (default 1)
//   uri         : жёсткий URI (включает uri_override)
//   tvs         : объект {"имя_ТВ":"значение", ...} — значения TV для этого ресурса
//   dry_run     : 1 — без сохранения
//   force_direct: 1 — принудительно проверить резервный путь (для отладки)
//
// ЗАПУСК:
//   curl.exe -s -X POST "<API_URL>" -H "X-Api-Token: <TOKEN>" -H "X-Api-User: <API_USER>" `
//     --data-urlencode "code@skills/create_resource.php" `
//     --data-urlencode 'p={"pagetitle":"Оставить заявку","parent":0,"template":37,"tvs":{"form_email_to":"info@site.ru"}}'

$P = array();
if (isset($_POST['p'])) {
    $P = json_decode($_POST['p'], true);
    if (!is_array($P)) { throw new Exception('Некорректный JSON в параметре p: ' . json_last_error_msg()); }
}
if (empty($P['pagetitle']) && empty($P['id'])) { throw new Exception('Нужно передать pagetitle (или id)'); }
$dry = !empty($P['dry_run']);
$forceDirect = !empty($P['force_direct']);

function cr_translit($s) {
    $map = array(
        'а'=>'a','б'=>'b','в'=>'v','г'=>'g','д'=>'d','е'=>'e','ё'=>'e','ж'=>'zh','з'=>'z','и'=>'i','й'=>'y','к'=>'k','л'=>'l',
        'м'=>'m','н'=>'n','о'=>'o','п'=>'p','р'=>'r','с'=>'s','т'=>'t','у'=>'u','ф'=>'f','х'=>'h','ц'=>'ts','ч'=>'ch',
        'ш'=>'sh','щ'=>'sch','ъ'=>'','ы'=>'y','ь'=>'','э'=>'e','ю'=>'yu','я'=>'ya',
    );
    $s = mb_strtolower(trim((string)$s), 'UTF-8');
    $s = strtr($s, $map);
    $s = preg_replace('/[^a-z0-9]+/u', '-', $s);
    $s = trim($s, '-');
    return $s !== '' ? $s : 'page-' . substr(md5(uniqid('', true)), 0, 6);
}

// ---- Правило проекта: процессор -> прямой API + событие + журнал ----
function cr_processor_exists($action) {
    $base = MODX_CORE_PATH . 'model/modx/processors/';
    $action = ltrim($action, '/');
    return is_file($base . $action . '.class.php') || is_file($base . $action . '.php');
}
function cr_run_processor($action, $data) {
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
function cr_log_manager($action, $classKey, $id) {
    global $modx;
    $uid = ($modx->user && $modx->user->get('id')) ? (int)$modx->user->get('id') : null;
    $modx->logManagerAction($action, $classKey, (int)$id, $uid);
}

// ---- Идемпотентный поиск ресурса ----
$res = null;
if (!empty($P['id'])) {
    $res = $modx->getObject('modResource', (int)$P['id']);
    if (!$res) { throw new Exception('Ресурс #' . (int)$P['id'] . ' не найден'); }
}
$pagetitle = isset($P['pagetitle']) ? (string)$P['pagetitle'] : $res->get('pagetitle');
$alias = !empty($P['alias']) ? (string)$P['alias'] : ($res ? $res->get('alias') : cr_translit($pagetitle));
$parent = isset($P['parent']) ? (int)$P['parent'] : ($res ? (int)$res->get('parent') : 0);

if (!$res) {
    $res = $modx->getObject('modResource', array('alias' => $alias, 'parent' => $parent, 'class_key' => 'modDocument'));
}
$isNew = !$res;
$action = $isNew ? 'created' : 'updated';
$id = $res ? (int)$res->get('id') : 0;

// ---- Базовые поля: для update сохраняем текущие значения, затем перекрываем переданными ----
$baseData = array();
if ($isNew) {
    $baseData = array(
        'pagetitle' => $pagetitle,
        'alias' => $alias,
        'parent' => $parent,
        'template' => 0,
        'content' => '',
        'published' => 1,
        'hidemenu' => 0,
        'menuindex' => 0,
        'searchable' => 1,
        'cacheable' => 1,
        'class_key' => 'modDocument',
        'context_key' => 'web',
    );
} else {
    $baseData = array(
        'pagetitle' => (string)$res->get('pagetitle'),
        'alias' => (string)$res->get('alias'),
        'parent' => (int)$res->get('parent'),
        'template' => (int)$res->get('template'),
        'context_key' => (string)$res->get('context_key'),
        'content_type' => (int)$res->get('content_type'),
        'isfolder' => (int)$res->get('isfolder'),
        'content' => (string)$res->getContent(),
        'introtext' => (string)$res->get('introtext'),
        'longtitle' => (string)$res->get('longtitle'),
        'description' => (string)$res->get('description'),
        'link_attributes' => (string)$res->get('link_attributes'),
        'published' => (int)$res->get('published'),
        'hidemenu' => (int)$res->get('hidemenu'),
        'menuindex' => (int)$res->get('menuindex'),
        'searchable' => (int)$res->get('searchable'),
        'cacheable' => (int)$res->get('cacheable'),
    );
    if ((int)$res->get('uri_override')) {
        $baseData['uri'] = (string)$res->get('uri');
        $baseData['uri_override'] = 1;
    }
}

$baseData['pagetitle'] = $pagetitle;
$baseData['alias'] = $alias;
$baseData['parent'] = $parent;
if (array_key_exists('template', $P)) { $baseData['template'] = (int)$P['template']; }
if (array_key_exists('content', $P)) { $baseData['content'] = (string)$P['content']; }
if (array_key_exists('intro', $P)) { $baseData['introtext'] = (string)$P['intro']; }
if (array_key_exists('longtitle', $P)) { $baseData['longtitle'] = (string)$P['longtitle']; }
if (array_key_exists('description', $P)) { $baseData['description'] = (string)$P['description']; }
if (array_key_exists('keywords', $P)) {
    $baseData['link_attributes'] = '';
    $baseData['tags'] = (string)$P['keywords'];
}
$baseData['published'] = array_key_exists('published', $P) ? (int)$P['published'] : (int)(isset($baseData['published']) ? $baseData['published'] : 1);
if (array_key_exists('hide_menu', $P)) { $baseData['hidemenu'] = (int)$P['hide_menu']; }
if (array_key_exists('menuindex', $P)) { $baseData['menuindex'] = (int)$P['menuindex']; }
if (array_key_exists('searchable', $P)) { $baseData['searchable'] = (int)$P['searchable']; }
if (array_key_exists('cacheable', $P)) { $baseData['cacheable'] = (int)$P['cacheable']; }
if (array_key_exists('uri', $P)) {
    $baseData['uri'] = (string)$P['uri'];
    $baseData['uri_override'] = 1;
}

// ---- TV: процессору передаём tv{id}, для резервного пути — setTVValue() ----
$tvValues = array();
$tvIds = array();
$processorTv = array();
$warnings = array();
if (!empty($P['tvs']) && is_array($P['tvs'])) {
    foreach ($P['tvs'] as $tvName => $tvVal) {
        $tv = $modx->getObject('modTemplateVar', array('name' => $tvName));
        if (!$tv) { $warnings[] = 'TV не найден: ' . $tvName; continue; }
        $value = is_array($tvVal) ? json_encode($tvVal, JSON_UNESCAPED_UNICODE) : (string)$tvVal;
        $tvValues[$tvName] = $value;
        $tvIds[$tvName] = (int)$tv->get('id');
        $processorTv['tv' . $tv->get('id')] = $value;
    }
}

// Если TV не привязаны к шаблону ресурса, процессор их не сохранит.
// В этом случае честно идём резервным путём: setTVValue + invokeEvent + logManagerAction.
$tvsNeedDirect = false;
$templateId = isset($baseData['template']) ? (int)$baseData['template'] : 0;
if ($tvIds) {
    foreach ($tvIds as $tvName => $tvId) {
        $linked = $templateId && $modx->getObject('modTemplateVarTemplate', array(
            'tmplvarid' => $tvId,
            'templateid' => $templateId,
        ));
        if (!$linked) {
            $tvsNeedDirect = true;
            $warnings[] = 'TV "' . $tvName . '" не привязан к шаблону #' . $templateId . ' — используется прямой API';
            break;
        }
    }
}

// ---- dry-run ----
if ($dry) {
    echo json_encode(array(
        'dry_run' => true,
        'via' => 'processor-or-direct',
        'action' => $action,
        'id' => $id,
        'pagetitle' => $pagetitle,
        'alias' => $alias,
        'parent' => $parent,
        'template' => isset($baseData['template']) ? (int)$baseData['template'] : 0,
        'content_length' => isset($baseData['content']) ? strlen((string)$baseData['content']) : 0,
        'tvs' => array_keys($tvValues),
        'warnings' => $warnings,
    ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return;
}

// ---- Уровень 1: процессор ----
$procAction = 'resource/' . ($isNew ? 'create' : 'update');
$via = 'processor';
if (!$forceDirect && !$tvsNeedDirect && cr_processor_exists($procAction)) {
    $procData = array_merge($baseData, $processorTv);
    // resource/update сохраняет TV только если непустой служебный параметр tvs.
    if ($tvIds) { $procData['tvs'] = array_values($tvIds); }
    if (!$isNew) { $procData['id'] = $id; }
    $response = cr_run_processor($procAction, $procData);
    $saved = $response->getObject();
    $id = (is_array($saved) && isset($saved['id'])) ? (int)$saved['id'] : $id;
} else {
    // ---- Уровень 2: прямой API + обязательные событие и журнал ----
    $via = 'direct';
    if ($isNew) {
        $res = $modx->newObject('modDocument');
        $res->set('class_key', 'modDocument');
        $res->set('context_key', 'web');
    }
    foreach ($baseData as $k => $v) {
        if ($k === 'content') { $res->setContent((string)$v); continue; }
        $res->set($k, $v);
    }
    if (!$res->save()) {
        $errs = ($modx->error && method_exists($modx->error, 'getErrors')) ? $modx->error->getErrors(true) : array();
        throw new Exception('Не удалось сохранить ресурс: ' . print_r($errs, true));
    }
    $id = (int)$res->get('id');

    foreach ($tvValues as $tvName => $value) { $res->setTVValue($tvName, $value); }

    $saved = $modx->getObject('modResource', $id);
    $modx->invokeEvent('OnDocFormSave', array(
        'mode'     => $isNew ? modSystemEvent::MODE_NEW : modSystemEvent::MODE_UPD,
        'id'       => $id,
        'resource' => &$saved,
    ));
    cr_log_manager($isNew ? 'resource_create' : 'resource_update', 'modResource', $id);
}

$saved = $modx->getObject('modResource', $id);
if (!$saved) { throw new Exception('Ресурс #' . $id . ' не найден после сохранения'); }

// Проверяем, что TV применились (особенно на процессорном пути).
foreach ($tvValues as $tvName => $expected) {
    $actual = $saved->getTVValue($tvName);
    if (is_array($actual)) { $actual = json_encode($actual, JSON_UNESCAPED_UNICODE); }
    if ((string)$actual !== (string)$expected) {
        $warnings[] = ($via === 'processor'
                ? 'TV не применился процессором (проверьте привязку TV к шаблону): '
                : 'TV не сохранился: ') . $tvName;
    }
}

$modx->cacheManager->refresh();
echo json_encode(array(
    'ok' => true,
    'via' => $via,
    'action' => $action,
    'id' => $id,
    'pagetitle' => $saved->get('pagetitle'),
    'alias' => $saved->get('alias'),
    'parent' => (int)$saved->get('parent'),
    'template' => (int)$saved->get('template'),
    'published' => (int)$saved->get('published'),
    'url' => $modx->makeUrl($id, '', '', 'full'),
    'tvs' => array_keys($tvValues),
    'warnings' => $warnings,
), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
