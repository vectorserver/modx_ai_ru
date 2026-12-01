<?php
// Автор: vectorserver
// skills/inspect_minishop2.php — READ-ONLY проверка базовых сущностей miniShop2.
// Ничего не изменяет и не сбрасывает кэш.
//
// Проверяет:
//   - варианты доставки (msDelivery) и способы оплаты (msPayment) + связи;
//   - производителей (msVendor);
//   - связи товаров (msLink, msProductLink);
//   - опции (msOption), значения опций товаров (msProductOption),
//     привязку опций к категориям (msCategoryOption);
//   - демо-картинки: 3 изображения на товар в msProductFile;
//   - JS/CSS темы в assets/<theme>/.
//
// ПАРАМЕТРЫ (POST, необязательно):
//   theme = auto            имя темы (по умолчанию auto)
//   products = 6,7,8        только указанные ID товаров (по умолчанию все)
//   p = {"theme":"auto"}    то же в JSON
//
// ЗАПУСК:
//   curl.exe -s -X POST $API_URL -H "X-Api-Token: $T" -H "X-Api-User: $U" `
//     --data-urlencode "code@skills/inspect_minishop2.php" -o request.json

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
function ms2_out($data) { echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); }
function ms2_rows($sql) {
    global $modx;
    $stmt = $modx->query($sql);
    return $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : array();
}
function ms2_list($v) {
    if (is_array($v)) { return array_values($v); }
    $v = trim((string)$v);
    if ($v === '') { return array(); }
    return array_values(array_filter(array_map('intval', explode(',', $v))));
}

try {
    $modx->getService('miniShop2');
    $theme = isset($P['theme']) && trim((string)$P['theme']) !== '' ? trim((string)$P['theme']) : 'auto';
    $ids = ms2_list(isset($P['products']) ? $P['products'] : '');

    $where = '';
    if ($ids) {
        $where = ' WHERE p.id IN (' . implode(',', array_map('intval', $ids)) . ')';
    }
    $products = ms2_rows(
        "SELECT p.id, p.pagetitle, p.alias, p.parent, p.published, d.price, d.image, d.thumb, d.vendor,
                (SELECT COUNT(*) FROM modx_ms2_product_files f
                  WHERE f.product_id = p.id AND f.parent = 0 AND f.type = 'image' AND f.active = 1) AS gallery_images,
                (SELECT COUNT(*) FROM modx_ms2_product_options o
                  WHERE o.product_id = p.id AND o.value <> '') AS filled_options
           FROM modx_ms2_products d
           JOIN modx_site_content p ON p.id = d.id"
        . $where . " ORDER BY p.id"
    );

    $base = MODX_BASE_PATH;
    $theme_assets = array();
    foreach (array('css', 'js', 'img') as $sub) {
        $dir = $base . 'assets/' . $theme . '/' . $sub;
        $theme_assets[$sub] = is_dir($dir);
    }
    $theme_files = array();
    foreach (array('css/style.css', 'js/jquery.min.js', 'js/theme.js') as $f) {
        $path = $base . 'assets/' . $theme . '/' . $f;
        $theme_files[$f] = is_file($path) ? array('exists' => true, 'size' => filesize($path)) : array('exists' => false);
    }

    $out = array(
        'ok' => true,
        'read_only' => true,
        'theme' => array(
            'name' => $theme,
            'assets_dir' => 'assets/' . $theme . '/',
            'dirs' => $theme_assets,
            'core_files' => $theme_files,
            'rule' => 'Все CSS/JS/картинки темы хранятся только в assets/<theme>/; статические шаблоны и чанки — в core/elements/templates/<theme>/',
        ),
        'deliveries' => ms2_rows("SELECT id, name, price, active, requires FROM modx_ms2_deliveries ORDER BY rank, id"),
        'payments' => ms2_rows("SELECT id, name, price, active FROM modx_ms2_payments ORDER BY rank, id"),
        'delivery_payments' => ms2_rows("SELECT delivery_id, payment_id FROM modx_ms2_delivery_payments ORDER BY delivery_id, payment_id"),
        'vendors' => ms2_rows("SELECT id, name, country, resource, logo FROM modx_ms2_vendors ORDER BY rank, id"),
        'links' => ms2_rows("SELECT id, type, name FROM modx_ms2_links ORDER BY id"),
        'product_links' => ms2_rows("SELECT link, master, slave FROM modx_ms2_product_links ORDER BY link, master, slave"),
        'options' => ms2_rows("SELECT id, `key`, caption, `type`, category FROM modx_ms2_options ORDER BY id"),
        'category_options' => ms2_rows("SELECT option_id, category_id, active, `required` FROM modx_ms2_category_options ORDER BY category_id, option_id"),
        'products' => $products,
        'counts' => array(
            'deliveries' => count(ms2_rows("SELECT id FROM modx_ms2_deliveries")),
            'payments' => count(ms2_rows("SELECT id FROM modx_ms2_payments")),
            'vendors' => count(ms2_rows("SELECT id FROM modx_ms2_vendors")),
            'links' => count(ms2_rows("SELECT id FROM modx_ms2_links")),
            'product_links' => count(ms2_rows("SELECT * FROM modx_ms2_product_links")),
            'options' => count(ms2_rows("SELECT id FROM modx_ms2_options")),
            'product_options' => count(ms2_rows("SELECT * FROM modx_ms2_product_options")),
            'category_options' => count(ms2_rows("SELECT * FROM modx_ms2_category_options")),
            'product_files' => count(ms2_rows("SELECT id FROM modx_ms2_product_files")),
        ),
    );
    $out['warnings'] = array();
    foreach ($products as $p) {
        if ((int)$p['gallery_images'] < 3) {
            $out['warnings'][] = 'Товар ' . $p['id'] . ': картинок в галерее ' . (int)$p['gallery_images'] . ' (нужно 3)';
        }
        if ((int)$p['filled_options'] < 1) {
            $out['warnings'][] = 'Товар ' . $p['id'] . ': нет заполненных опций';
        }
    }
    if (!$out['deliveries']) { $out['warnings'][] = 'Нет вариантов доставки'; }
    if (!$out['payments']) { $out['warnings'][] = 'Нет способов оплаты'; }
    if (!$out['vendors']) { $out['warnings'][] = 'Нет производителей'; }
    if (!$out['links']) { $out['warnings'][] = 'Нет типов связей товаров'; }
    if (!$out['options']) { $out['warnings'][] = 'Нет опций'; }
    if (!$theme_files['css/style.css']['exists']) { $out['warnings'][] = 'Не найден assets/' . $theme . '/css/style.css'; }
    if (!$theme_files['js/theme.js']['exists']) { $out['warnings'][] = 'Не найден assets/' . $theme . '/js/theme.js'; }

    ms2_out($out);
} catch (Throwable $e) {
    ms2_out(array('ok' => false, 'error' => $e->getMessage()));
}
