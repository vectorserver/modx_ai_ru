<?php
// Автор: vectorserver
// skills/create_category.php — идемпотентное создание/обновление категорий miniShop2 (msCategory).
//
// ПАРАМЕТРЫ (POST поле p, JSON):
//   categories : массив категорий ИЛИ одна категория полями верхнего уровня
//     pagetitle  : обязательный заголовок
//     alias      : псевдоним (если пусто — транслит из pagetitle)
//     parent     : ID родителя (default 0)
//     template   : ID шаблона (default 0)
//     content    : описание категории (HTML без <html>/<body>)
//     description: SEO/meta описание
//     published  : 1/0 (default 1)
//     hide_menu  : 1/0 (default 0)
//     menuindex  : int
//     isfolder   : 1/0 (default 1)
//   dry_run : 1 — без сохранения
//
// Идемпотентность: поиск по alias + parent среди msCategory.
// Используется штатный процессор miniShop2 mgr/category/create|update
// (те же проверки, события OnDocFormSave и запись в журнал).
//
// ЗАПУСК:
//   curl.exe -s -X POST $API_URL -H "X-Api-Token: $T" -H "X-Api-User: $U" `
//     --data-urlencode "code@skills/create_category.php" --data-urlencode "p@-" -o request.json

$P = array();
if (isset($_POST['p'])) {
    $P = json_decode($_POST['p'], true);
    if (!is_array($P)) { throw new Exception('Некорректный JSON в параметре p: ' . json_last_error_msg()); }
}

function cat_translit($s) {
    $map = array('а'=>'a','б'=>'b','в'=>'v','г'=>'g','д'=>'d','е'=>'e','ё'=>'e','ж'=>'zh','з'=>'z','и'=>'i','й'=>'y','к'=>'k','л'=>'l',
        'м'=>'m','н'=>'n','о'=>'o','п'=>'p','р'=>'r','с'=>'s','т'=>'t','у'=>'u','ф'=>'f','х'=>'h','ц'=>'ts','ч'=>'ch',
        'ш'=>'sh','щ'=>'sch','ъ'=>'','ы'=>'y','ь'=>'','э'=>'e','ю'=>'yu','я'=>'ya');
    $s = mb_strtolower(trim((string)$s), 'UTF-8');
    $s = strtr($s, $map);
    $s = preg_replace('/[^a-z0-9]+/u', '-', $s);
    $s = trim($s, '-');
    return $s !== '' ? $s : 'category-' . substr(md5(uniqid('', true)), 0, 6);
}

function cat_ms_processor($action, $data) {
    global $modx;
    $core = $modx->getOption('minishop2.core_path', null, $modx->getOption('core_path') . 'components/minishop2/');
    $file = $core . 'processors/mgr/' . $action . '.class.php';
    if (!is_file($file)) { throw new Exception('Процессор miniShop2 не найден: ' . $action); }
    $src = file_get_contents($file);
    if (preg_match("/class\s+([A-Za-z0-9_]+)\s+extends/", $src, $m)) {
        $className = $m[1];
    } elseif (preg_match("/return\s+['\"]([A-Za-z0-9_]+)['\"]\s*;/", $src, $m)) {
        $className = $m[1];
    } else {
        throw new Exception('Не удалось определить класс процессора в ' . $file);
    }
    if (!class_exists($className)) { require_once $file; }
    if (!class_exists($className)) { throw new Exception('Класс процессора не найден: ' . $className); }
    $processor = call_user_func_array(array($className, 'getInstance'), array(&$modx, $className, $data));
    $processor->setPath($file);
    return $processor->run();
}

function cat_errors($response) {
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

try {
    $modx->getService('miniShop2');
    require_once MODX_CORE_PATH . 'model/modx/modprocessor.class.php';

    $cats = isset($P['categories']) && is_array($P['categories']) ? $P['categories'] : array($P);
    $dryRun = !empty($P['dry_run']) || (isset($cats[0]) && !empty($cats[0]['dry_run']));
    $out = array('ok' => true, 'dry_run' => $dryRun, 'categories' => array());

    $defaults = array(
        'parent' => 0,
        'template' => 0,
        'published' => 1,
        'hidemenu' => 0,
        'menuindex' => 0,
        'isfolder' => 1,
        'searchable' => 1,
        'cacheable' => 1,
        'richtext' => 0,
        'class_key' => 'msCategory',
    );

    foreach ($cats as $c) {
        if (!is_array($c)) { continue; }
        $pagetitle = isset($c['pagetitle']) ? trim((string)$c['pagetitle']) : '';
        $alias = isset($c['alias']) ? trim((string)$c['alias']) : '';
        if ($alias === '') { $alias = cat_translit($pagetitle); }
        if ($pagetitle === '') { $pagetitle = $alias; }
        $parent = isset($c['parent']) ? (int)$c['parent'] : 0;

        $existing = $modx->getObject('msCategory', array('alias' => $alias, 'parent' => $parent, 'deleted' => 0));
        $data = array_merge($defaults, $c);
        $data['pagetitle'] = $pagetitle;
        $data['alias'] = $alias;
        $data['parent'] = $parent;

        if ($existing) {
            $data['id'] = (int)$existing->get('id');
            $action = 'category/update';
            $verb = 'updated';
        } else {
            $action = 'category/create';
            $verb = 'created';
        }

        if ($dryRun) {
            $out['categories'][] = array('action' => $action, 'verb' => $verb, 'pagetitle' => $pagetitle, 'alias' => $alias, 'parent' => $parent, 'id' => $existing ? (int)$existing->get('id') : 0);
            continue;
        }

        $response = cat_ms_processor($action, $data);
        if (!$response || $response->isError()) {
            throw new Exception($action . ' завершился ошибкой: ' . implode('; ', cat_errors($response)));
        }
        $saved = $response->getObject();
        $id = is_array($saved) && isset($saved['id']) ? (int)$saved['id'] : ($existing ? (int)$existing->get('id') : 0);
        if (!$id) { throw new Exception('Процессор не вернул ID категории'); }

        $fresh = $modx->getObject('msCategory', $id, false);
        $out['categories'][] = array(
            'id' => $id,
            'verb' => $verb,
            'via' => 'processor',
            'pagetitle' => $fresh ? $fresh->get('pagetitle') : null,
            'alias' => $fresh ? $fresh->get('alias') : null,
            'parent' => $fresh ? (int)$fresh->get('parent') : null,
            'template' => $fresh ? (int)$fresh->get('template') : null,
            'url' => $fresh ? $modx->makeUrl($id, 'web', '', 'full') : null,
        );
    }
    if (!$dryRun) { $modx->cacheManager->refresh(array('auto_assign' => array())); }
    echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    echo json_encode(array('ok' => false, 'error' => $e->getMessage()), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}
