<?php
// Обновление цен товаров miniShop2 +50% + текст про инфляцию в introtext
// Работает через msProductData + processор product/update
// dry_run=1 — только план, без записи

$P = array();
foreach ($_POST as $k => $v) { if ($k !== 'code' && $k !== 'token') { $P[$k] = $v; } }

$dry_run = isset($P['dry_run']) && (string)$P['dry_run'] === '1';
$product_ids = isset($P['ids']) ? $P['ids'] : '6,7,8,9,10,11,12,13,14';
$id_list = array();
foreach (explode(',', $product_ids) as $id) { $id = trim($id); if ($id !== '') { $id_list[] = (int)$id; } }

$out = array('dry_run' => $dry_run, 'products' => array());

foreach ($id_list as $id) {
    $product = $modx->getObject('msProduct', $id);
    if (!$product) {
        $out['products'][] = array('id' => $id, 'error' => 'not_found');
        continue;
    }

    $dataObj = $modx->getObject('msProductData', array('id' => $id));
    if (!$dataObj) {
        $out['products'][] = array('id' => $id, 'error' => 'msProductData_not_found');
        continue;
    }

    $old_price = (float)$dataObj->get('price');
    $new_price = round($old_price * 1.5, 2);

    // introtext (описание в карточке)
    $old_intro = (string)$product->get('introtext');
    $inflation_note = "\n\n⚠️ В связи с инфляцией 2026 года цены увеличены на 50%.";
    $new_intro = $old_intro . $inflation_note;

    $out['products'][] = array(
        'id' => $id,
        'pagetitle' => (string)$product->get('pagetitle'),
        'old_price' => $old_price,
        'new_price' => $new_price,
        'introtext_before' => $old_intro,
        'introtext_after' => $new_intro,
    );

    if (!$dry_run) {
        // Обновляем introtext через msProduct
        $product->set('introtext', $new_intro);
        $product->save();

        // Обновляем цену через msProductData
        $dataObj->set('price', $new_price);
        $dataObj->save();

        // События
        $modx->invokeEvent('OnDocFormSave', array(
            'mode' => modSystemEvent::MODE_UPD,
            'id' => $id,
            'resource' => &$product,
        ));
        $modx->logManagerAction('product_update', 'msProduct', $id);

        $modx->invokeEvent('msOnUpdateOrderProduct');
    }
}

$out['summary'] = array(
    'total' => count($id_list),
    'dry_run' => $dry_run,
    'timestamp' => date('c'),
);

echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
