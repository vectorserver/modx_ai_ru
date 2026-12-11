<?php
// Автор: vectorserver
// skills/create_product.php — идемпотентное создание/обновление товаров miniShop2.
//
// ПАРАМЕТРЫ (JSON в поле p или обычные POST-поля):
//   products = JSON-массив товаров ИЛИ один товар через поля ниже
//   pagetitle, alias, parent, template, price, old_price, article, weight,
//   content, introtext, description, longtitle, published, new, popular, favorite,
//   made_in, source, dry_run
//
// Пример (PowerShell 5.1, JSON через stdin):
//   '{"products":[
//      {"pagetitle":"Товар А","alias":"tovar-a","parent":315,"price":1500},
//      {"pagetitle":"Товар Б","alias":"tovar-b","parent":315,"price":2500}
//    ]}' | curl.exe -s -X POST $API_URL -H "X-Api-Token: $T" -H "X-Api-User: $U" `
//      --data-urlencode "code@skills/create_product.php" --data-urlencode "p@-" -o request.json
//
// ВАЖНО (MODX 2.8.9 + miniShop2): msProduct при загрузке модели сам делает
// require файлов processors/mgr/product/create.class.php и update.class.php.
// Поэтому $modx->runProcessor('product/create') получает из include_once "1" и
// ищет несуществующий modProductCreateProcessor. Навык создаёт штатный класс
// процессора напрямую (getInstance + run): те же проверки, события и журнал.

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
function sk_out($data) { echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); }
function sk_int($v, $def = 0) { return ($v === null || $v === '') ? $def : (int)$v; }
function sk_num($v, $def = 0) { return ($v === null || $v === '') ? $def : (float)$v; }

function sk_ms_processor($action, $data) {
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
function sk_ms_errors($response) {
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
function sk_manager_log($action, $classKey, $objectId) {
    global $modx;
    $userId = ($modx->user && $modx->user->get('id')) ? (int)$modx->user->get('id') : null;
    $modx->logManagerAction($action, $classKey, $objectId, $userId);
    return $userId;
}

try {
    $P = sk_p();
    $P = isset($P['products']) ? $P : (isset($P[0]) ? $P : array($P));
    $products = isset($P['products']) && is_array($P['products']) ? $P['products'] : $P;
    $dryRun = !empty($P['dry_run']) || !empty($products['dry_run'])
        || (isset($products[0]) && !empty($products[0]['dry_run']));
    $modx->getService('miniShop2');
    require_once MODX_CORE_PATH . 'model/modx/modprocessor.class.php';

    $defaults = array(
        'parent' => 315,
        'template' => 1,
        'published' => 1,
        'hidemenu' => 1,
        'searchable' => 1,
        'cacheable' => 1,
        'richtext' => 0,
        'source' => $modx->getOption('ms2_product_source_default', null, 3),
        'class_key' => 'msProduct',
        'context_key' => 'web',
    );

    $out = array('ok' => true, 'dry_run' => $dryRun, 'products' => array());
    foreach ($products as $p) {
        if (!is_array($p)) { continue; }
        $alias = isset($p['alias']) ? trim((string)$p['alias']) : '';
        $pagetitle = isset($p['pagetitle']) ? trim((string)$p['pagetitle']) : '';
        if ($pagetitle === '' && $alias === '') { throw new Exception('Нужен pagetitle или alias'); }

        $criteria = array('parent' => sk_int(isset($p['parent']) ? $p['parent'] : $defaults['parent']), 'deleted' => 0);
        if ($alias !== '') { $criteria['alias'] = $alias; }
        else { $criteria['pagetitle'] = $pagetitle; }
        $existing = $modx->getObject('msProduct', $criteria);

        $data = array_merge($defaults, $p);
        if ($existing) { $data['id'] = (int)$existing->get('id'); $action = 'product/update'; $verb = 'updated'; }
        else { $action = 'product/create'; $verb = 'created'; }

        if ($dryRun) {
            $out['products'][] = array('action' => $action, 'verb' => $verb, 'alias' => $alias, 'pagetitle' => $pagetitle, 'id' => $existing ? (int)$existing->get('id') : 0);
            continue;
        }

        // ЛОВУШКА: при обновлении НЕСКОЛЬКИХ товаров в одном запуске второй и последующие
        // вызовы процессора падают с permission_denied_processor. Переавторизуемся перед каждым.
        $uid = ($modx->user && $modx->user->get('id')) ? (int)$modx->user->get('id') : null;
        if ($uid) {
            $modx->user = $modx->getObject('modUser', $uid);
            $modx->getUser('mgr', true);
        }
        $modx->error->reset();

        $response = sk_ms_processor($action, $data);
        if (!$response || $response->isError()) {
            throw new Exception($action . ' завершился ошибкой: ' . implode('; ', sk_ms_errors($response)));
        }
        $saved = $response->getObject();
        $id = is_array($saved) && isset($saved['id']) ? (int)$saved['id'] : ($existing ? (int)$existing->get('id') : 0);
        if (!$id) { throw new Exception('Процессор не вернул ID товара'); }

        $fresh = $modx->getObject('msProduct', $id, false);
        $fd = $modx->getObject('msProductData', $id, false);
        $out['products'][] = array(
            'id' => $id,
            'verb' => $verb,
            'via' => 'processor',
            'pagetitle' => $fresh ? $fresh->get('pagetitle') : null,
            'alias' => $fresh ? $fresh->get('alias') : null,
            'parent' => $fresh ? (int)$fresh->get('parent') : null,
            'template' => $fresh ? (int)$fresh->get('template') : null,
            'published' => $fresh ? (int)$fresh->get('published') : null,
            'url' => $fresh ? $modx->makeUrl($id, 'web', '', 'full') : null,
            'price' => $fd ? (float)$fd->get('price') : null,
            'old_price' => $fd ? (float)$fd->get('old_price') : null,
            'article' => $fd ? $fd->get('article') : null,
            'weight' => $fd ? (float)$fd->get('weight') : null,
        );
    }
    if (!$dryRun) { $modx->cacheManager->refresh(array('auto_assign' => array())); }
    sk_out($out);
} catch (Throwable $e) {
    sk_out(array('ok' => false, 'error' => $e->getMessage()));
}
