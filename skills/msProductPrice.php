<?php
// Автор: vectorserver
// skills/set_product_price.php — смена цены товара miniShop2 по артикулу (TV sku) или по id.
//
// ПАРАМЕТРЫ (POST-поля):
//   article = артикул товара (TV sku / msProductData.article), например F026407006
//   id      = id товара (альтернатива article)
//   price   = новая цена (обязательна)
//   old_price = опционально новая цена «до скидки»
//   dry_run = 1 — только показать, что будет изменено
//
// ПРИНЦИП: Уровень 1 — штатный процессор msProductUpdateProcessor (getInstance+run,
// т.к. $modx->runProcessor('product/update') ломается на include_once в 2.8.9).
// Процессор вызывает handleCheckBoxes() и обнуляет published/cacheable/searchable,
// если их не передать, поэтому навык отправляет ПОЛНЫЙ текущий набор полей ресурса.
// Уровень 2 (резерв) — прямой xPDO: msProductData->save() + invokeEvent + logManagerAction.

if (!function_exists('sk_p')) {
    function sk_p() {
        $P = array();
        if (isset($_POST['p']) && trim((string)$_POST['p']) !== '') {
            $j = json_decode($_POST['p'], true);
            if (!is_array($j)) { throw new Exception('Некорректный JSON в поле p: ' . json_last_error_msg()); }
            $P = $j;
        }
        foreach ($_POST as $k => $v) {
            if ($k === 'code' || $k === 'token' || $k === 'p') { continue; }
            $P[$k] = $v;
        }
        return $P;
    }
}
if (!function_exists('sk_rows')) {
    function sk_rows($sql, $args = array()) {
        global $modx;
        if (!empty($args)) {
            foreach ($args as $a) {
                $qv = (is_int($a) || is_float($a)) ? (string)$a : $modx->quote((string)$a);
                $p = strpos($sql, '?');
                if ($p === false) { break; }
                $sql = substr_replace($sql, $qv, $p, 1);
            }
        }
        $stmt = $modx->query($sql);
        return $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : array();
    }
}
if (!function_exists('sk_out')) {
    function sk_out($data) {
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
if (!function_exists('sk_log_manager')) {
    function sk_log_manager($action, $classKey, $objectId) {
        global $modx;
        $userId = ($modx->user && $modx->user->get('id')) ? (int)$modx->user->get('id') : null;
        $modx->logManagerAction($action, $classKey, $objectId, $userId);
        return $userId;
    }
}

// Поля ресурса, которые процессор сбрасывает/меняет, если не передать их явно.
function sk_pp_resource_data($res) {
    $fields = array(
        'pagetitle', 'longtitle', 'description', 'alias', 'introtext', 'content',
        'template', 'parent', 'menuindex', 'published', 'hidemenu', 'searchable',
        'cacheable', 'richtext', 'isfolder', 'deleted', 'uri_override', 'syncsite',
        'menutitle', 'link_attributes', 'type', 'content_type', 'class_key',
        'context_key', 'publishedon', 'pub_date', 'unpub_date', 'privateweb',
        'privategrp', 'privatemgr', 'content_dispo',
    );
    $data = array();
    foreach ($fields as $f) {
        if ($res->_fieldMeta && array_key_exists($f, $res->_fieldMeta)) {
            $data[$f] = $res->get($f);
        }
    }
    // checkbox-поля приводим к 0/1, чтобы процессор не «додумывал» значения
    foreach (array('published', 'hidemenu', 'searchable', 'cacheable', 'richtext',
                   'isfolder', 'deleted', 'uri_override', 'syncsite') as $cb) {
        if (array_key_exists($cb, $data)) { $data[$cb] = (int)$data[$cb]; }
    }
    return $data;
}

function sk_pp_ms_processor($action, $data) {
    global $modx;
    $core = $modx->getOption('minishop2.core_path', null, $modx->getOption('core_path') . 'components/minishop2/');
    $file = $core . 'processors/mgr/' . $action . '.class.php';
    if (!is_file($file)) { throw new Exception('Процессор miniShop2 не найден: ' . $action); }
    $src = file_get_contents($file);
    if (!preg_match("/return\s+['\"]([A-Za-z0-9_]+)['\"]\s*;/", $src, $m)) {
        throw new Exception('Не удалось определить класс процессора в ' . $file);
    }
    $className = $m[1];
    if (!class_exists($className)) { require_once $file; }
    if (!class_exists($className)) { throw new Exception('Класс процессора не найден: ' . $className); }
    $processor = call_user_func_array(array($className, 'getInstance'), array(&$modx, $className, $data));
    $processor->setPath($file);
    return $processor->run();
}

function sk_pp_errors($response) {
    $msgs = array();
    if (!$response) { return array('процессор не вернул ответ'); }
    if ($response->getMessage() !== '') { $msgs[] = $response->getMessage(); }
    foreach ((array)$response->getFieldErrors() as $fe) {
        $field = is_object($fe) ? (isset($fe->field) ? $fe->field : '') : (isset($fe['field']) ? $fe['field'] : '');
        $message = is_object($fe) ? (isset($fe->message) ? $fe->message : '') : (isset($fe['message']) ? $fe['message'] : '');
        if ($message !== '') { $msgs[] = ($field !== '' ? $field . ': ' : '') . $message; }
    }
    return $msgs;
}

// Снимок значимых полей для контроля «ничего лишнего не изменилось».
function sk_pp_snapshot($id) {
    global $modx;
    $res = $modx->getObject('modResource', $id, false);
    $msd = $modx->getObject('msProductData', $id, false);
    if (!$res) { return null; }
    $snap = array(
        'pagetitle' => $res->get('pagetitle'),
        'alias' => $res->get('alias'),
        'template' => (int)$res->get('template'),
        'parent' => (int)$res->get('parent'),
        'published' => (int)$res->get('published'),
        'deleted' => (int)$res->get('deleted'),
        'cacheable' => (int)$res->get('cacheable'),
        'searchable' => (int)$res->get('searchable'),
        'hidemenu' => (int)$res->get('hidemenu'),
        'isfolder' => (int)$res->get('isfolder'),
        'menuindex' => (int)$res->get('menuindex'),
        'class_key' => $res->get('class_key'),
        'content_md5' => md5((string)$res->get('content')),
        'longtitle' => $res->get('longtitle'),
        'description' => $res->get('description'),
        'introtext' => md5((string)$res->get('introtext')),
    );
    if ($msd) {
        $snap['price'] = (float)$msd->get('price');
        $snap['old_price'] = (float)$msd->get('old_price');
        $snap['article'] = $msd->get('article');
        $snap['weight'] = (float)$msd->get('weight');
        $snap['vendor'] = (int)$msd->get('vendor');
        $snap['source'] = (int)$msd->get('source');
    }
    return $snap;
}

try {
    $P = sk_p();
    $dryRun = !empty($P['dry_run']);
    $id = isset($P['id']) ? (int)$P['id'] : 0;
    $article = isset($P['article']) ? trim((string)$P['article']) : '';
    if (!isset($P['price']) || trim((string)$P['price']) === '') { throw new Exception('Обязательный параметр отсутствует: price'); }
    $newPrice = (float)str_replace(',', '.', trim((string)$P['price']));
    if ($newPrice < 0) { throw new Exception('Цена не может быть отрицательной'); }
    $newOldPrice = (isset($P['old_price']) && trim((string)$P['old_price']) !== '')
        ? (float)str_replace(',', '.', trim((string)$P['old_price'])) : null;

    $modx->getService('miniShop2');
    require_once MODX_CORE_PATH . 'model/modx/modprocessor.class.php';

    // --- Поиск товара ---
    $product = null;
    if ($article !== '') {
        $tvIds = sk_rows("SELECT id FROM " . $modx->getTableName('modTemplateVar') . " WHERE name = 'sku'");
        if (!empty($tvIds)) {
            $rows = sk_rows("SELECT contentid FROM " . $modx->getTableName('modTemplateVarResource')
                . " WHERE tmplvarid = ? AND value = ? LIMIT 5", array((int)$tvIds[0]['id'], $article));
            foreach ($rows as $row) {
                $cand = $modx->getObject('msProduct', array('id' => (int)$row['contentid'], 'deleted' => 0));
                if ($cand) { $product = $cand; break; }
            }
        }
        if (!$product) {
            $msd = $modx->getObject('msProductData', array('article' => $article));
            if ($msd) { $product = $modx->getObject('msProduct', array('id' => (int)$msd->get('id'), 'deleted' => 0)); }
        }
        if (!$product) { throw new Exception('Товар с артикулом ' . $article . ' не найден'); }
    } elseif ($id > 0) {
        $product = $modx->getObject('msProduct', array('id' => $id, 'deleted' => 0));
        if (!$product) { throw new Exception('Товар с id=' . $id . ' не найден'); }
    } else {
        throw new Exception('Нужен параметр article или id');
    }

    $id = (int)$product->get('id');
    $before = sk_pp_snapshot($id);

    $out = array(
        'ok' => true,
        'dry_run' => $dryRun,
        'id' => $id,
        'pagetitle' => $before['pagetitle'],
        'article' => $before['article'],
        'price_before' => $before['price'],
        'price_after' => $newPrice,
    );

    if ($dryRun) {
        $out['action'] = 'product/update';
        $out['fields_to_send'] = 'полный набор текущих полей ресурса + price';
        sk_out($out);
        exit;
    }

    // --- Уровень 1: штатный процессор ---
    $data = sk_pp_resource_data($product);
    $data['id'] = $id;
    $data['price'] = $newPrice;
    if ($newOldPrice !== null) { $data['old_price'] = $newOldPrice; }
    // vendor в update-процессоре читается напрямую из properties — передаём, чтобы не было notice
    $msd = $modx->getObject('msProductData', $id, false);
    if ($msd) { $data['vendor'] = (int)$msd->get('vendor'); }

    $via = 'processor';
    $warnings = array();
    try {
        $response = sk_pp_ms_processor('product/update', $data);
        if (!$response || $response->isError()) {
            throw new Exception('product/update: ' . implode('; ', sk_pp_errors($response)));
        }
    } catch (Throwable $e) {
        // --- Уровень 2: прямой xPDO ---
        $via = 'direct';
        $msd = $msd ? $msd : $modx->getObject('msProductData', $id);
        if (!$msd) { throw new Exception($e->getMessage() . ' | резерв: msProductData(' . $id . ') не найден'); }
        $msd->set('price', $newPrice);
        if ($newOldPrice !== null) { $msd->set('old_price', $newOldPrice); }
        if (!$msd->save()) {
            throw new Exception($e->getMessage() . ' | прямое сохранение msProductData не удалось');
        }
        $res = $modx->getObject('modResource', $id);
        if ($res) {
            $modx->invokeEvent('OnDocFormSave', array(
                'mode' => modSystemEvent::MODE_UPD,
                'id' => $id,
                'resource' => &$res,
            ));
        }
        sk_log_manager('product_update', 'msProduct', $id);
        $warnings[] = 'процессор не сработал, применён прямой API: ' . $e->getMessage();
    }

    // --- Контроль результата ---
    $after = sk_pp_snapshot($id);
    $changed = array();
    foreach ($before as $k => $v) {
        if (in_array($k, array('price', 'old_price'), true)) { continue; }
        if (!array_key_exists($k, $after)) { continue; }
        if ($after[$k] !== $v) { $changed[$k] = array('before' => $v, 'after' => $after[$k]); }
    }

    $modx->cacheManager->refresh(array('auto_assign' => array()));

    $out['via'] = $via;
    $out['action'] = 'product/update';
    $out['price_now'] = $after['price'];
    $out['old_price_now'] = $after['old_price'];
    $out['published'] = $after['published'];
    $out['changed_fields'] = $changed;
    $out['warnings'] = $warnings;
    $out['ok'] = (abs($after['price'] - $newPrice) < 0.0001);
    if (!$out['ok']) { $out['error'] = 'Цена не изменилась'; }
    sk_out($out);
} catch (Throwable $e) {
    sk_out(array('ok' => false, 'error' => $e->getMessage()));
}
