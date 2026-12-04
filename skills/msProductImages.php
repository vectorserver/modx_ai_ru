<?php
// Автор: vectorserver
// skills/set_product_images.php — идемпотентно обновляет поля image/thumb товара
// по уже загруженной галерее miniShop2 (msProductFile).
//
// Зачем: файлы галереи могут быть на месте, а в msProductData.image/thumb — NULL.
// Метод msProductData::updateProductImage() берёт первый активный файл галереи,
// сортирует изображения, записывает image = url оригинала и thumb = url превью.
//
// ПАРАМЕТРЫ (POST, необязательно):
//   ids = 6,7,8          только указанные ID товаров (по умолчанию все)
//   dry_run = 1          показать план без сохранения
//   p = {"ids":"6,7"}    то же в JSON
//
// ЗАПУСК:
//   curl.exe -s -X POST $API_URL -H "X-Api-Token: $T" -H "X-Api-User: $U" `
//     --data-urlencode "code@skills/set_product_images.php" -o request.json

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
function spi_out($data) { echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); }
function spi_rows($sql) {
    global $modx;
    $stmt = $modx->query($sql);
    return $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : array();
}
function spi_ids($v) {
    if (is_array($v)) { return array_values(array_filter(array_map('intval', $v))); }
    $v = trim((string)$v);
    if ($v === '') { return array(); }
    return array_values(array_filter(array_map('intval', explode(',', $v))));
}
function spi_log($id) {
    global $modx;
    $userId = ($modx->user && $modx->user->get('id')) ? (int)$modx->user->get('id') : null;
    $modx->logManagerAction('msproduct_update', 'msProduct', $id, $userId);
}

try {
    $modx->getService('miniShop2');
    $ids = spi_ids(isset($P['ids']) ? $P['ids'] : '');
    $dryRun = !empty($P['dry_run']);

    if (!$ids) {
        foreach (spi_rows("SELECT id FROM modx_ms2_products ORDER BY id") as $row) {
            $ids[] = (int)$row['id'];
        }
    }
    if (!$ids) { throw new Exception('Не найдено ни одного товара miniShop2'); }

    $out = array('ok' => true, 'dry_run' => $dryRun, 'products' => array());
    foreach ($ids as $id) {
        $data = $modx->getObject('msProductData', $id);
        if (!$data) {
            $out['products'][] = array('id' => $id, 'skipped' => 'msProductData_not_found');
            continue;
        }
        $gallery = (int)$modx->getCount('msProductFile', array(
            'product_id' => $id,
            'parent' => 0,
            'type' => 'image',
            'active' => 1,
        ));
        $before = array('image' => $data->get('image'), 'thumb' => $data->get('thumb'));

        if (!$gallery) {
            $out['products'][] = array('id' => $id, 'skipped' => 'no_gallery_images', 'image' => $before['image'], 'thumb' => $before['thumb']);
            continue;
        }
        if ($dryRun) {
            $out['products'][] = array('id' => $id, 'action' => 'would_update', 'gallery_images' => $gallery, 'before' => $before);
            continue;
        }

        $thumb = $data->updateProductImage();
        $fresh = $modx->getObject('msProductData', $id, false);
        spi_log($id);
        $out['products'][] = array(
            'id' => $id,
            'action' => 'updated',
            'gallery_images' => $gallery,
            'before' => $before,
            'image' => $fresh ? $fresh->get('image') : null,
            'thumb' => $fresh ? $fresh->get('thumb') : null,
            'thumb_returned' => $thumb,
        );
    }

    if (!$dryRun) {
        $modx->cacheManager->refresh(array('auto_assign' => array()));
    }
    spi_out($out);
} catch (Throwable $e) {
    spi_out(array('ok' => false, 'error' => $e->getMessage()));
}
