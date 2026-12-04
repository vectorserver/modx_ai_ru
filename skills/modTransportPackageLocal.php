<?php
// Автор: vectorserver
// skills/scan_local_packages.php — поиск и установка ЛОКАЛЬНЫХ transport-пакетов из core/packages.
// Сканирование — штатный процессор `workspace/packages/scanlocal` (регистрирует *.transport.zip
// в modTransportPackage). Установка — штатный процессор `workspace/packages/install`.
//
// ПАРАМЕТРЫ (обычные POST-поля):
//   install    = 0 (по умолчанию) — только показать локальные неустановленные пакеты
//                1 — установить их
//   signatures = CSV-список подписей для установки (необязательно; по умолчанию все
//                локальные неустановленные)
//   dry_run    = 1 — показать план даже при install=1
//
// ЗАПУСК (PowerShell):
//   curl.exe -s -X POST $API_URL -H "X-Api-Token: $API_TOKEN" -H "X-Api-User: $API_USER" `
//     --data-urlencode "code@skills/scan_local_packages.php" -o request.json
//   ... -d "install=1"

$P = array();
foreach ($_POST as $k => $v) { if ($k === 'code' || $k === 'token' || $k === 'p') { continue; } $P[$k] = $v; }

$doInstall = !empty($P['install']);
$dryRun    = !empty($P['dry_run']);
$only = array();
if (isset($P['signatures']) && trim((string)$P['signatures']) !== '') {
    foreach (explode(',', (string)$P['signatures']) as $s) {
        $s = trim($s);
        if ($s !== '') { $only[] = strtolower($s); }
    }
}

@set_time_limit(0);

$out = array('scan' => null, 'local_packages' => array(), 'results' => array());

// ---------- 1. Сканирование core/packages ----------
$scan = $modx->runProcessor('workspace/packages/scanlocal', array('workspace' => 1));
if (!$scan) {
    throw new Exception('Процессор workspace/packages/scanlocal не вернул ответ');
}
if ($scan->isError()) {
    throw new Exception('Ошибка сканирования локальных пакетов: ' . $scan->getMessage());
}
$out['scan'] = 'ok';

// ---------- 2. Список локальных неустановленных ----------
$tp = $modx->getTableName('transport.modTransportPackage');
$sql = 'SELECT signature, package_name, version_major, version_minor, version_patch, `release`, '
     . 'installed, provider, state FROM ' . $tp . ' ORDER BY signature';
$st = $modx->query($sql);
$rows = $st ? $st->fetchAll(PDO::FETCH_ASSOC) : array();

$packagesDir = rtrim($modx->getOption('core_path'), '/\\') . '/packages/';
$local = array();
foreach ($rows as $r) {
    $installed = !empty($r['installed']) && $r['installed'] !== '0000-00-00 00:00:00';
    if ($installed) { continue; }
    $zip = $packagesDir . $r['signature'] . '.transport.zip';
    if (!is_file($zip)) { continue; } // не локальный пакет — пропускаем
    $r['zip'] = $r['signature'] . '.transport.zip';
    $r['zip_size'] = filesize($zip);
    $local[] = $r;
}
$out['local_packages'] = $local;

if (!$doInstall || $dryRun) {
    $out['action'] = $dryRun ? 'dry_run' : 'list_only';
    $out['note'] = 'Для установки передайте install=1';
    echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return;
}

// ---------- 3. Установка ----------
foreach ($local as $r) {
    $sig = $r['signature'];
    if (!empty($only) && !in_array(strtolower($sig), $only, true)) { continue; }

    $item = array(
        'signature' => $sig,
        'package_name' => $r['package_name'],
        'version' => $r['version_major'] . '.' . $r['version_minor'] . '.' . $r['version_patch'] . '-' . $r['release'],
    );
    try {
        $resp = $modx->runProcessor('workspace/packages/install', array('signature' => $sig));
        if (!$resp) { throw new Exception('нет ответа процессора'); }
        if ($resp->isError()) {
            throw new Exception($resp->getMessage() . ' | ' . json_encode($resp->getFieldErrors(), JSON_UNESCAPED_UNICODE));
        }
        $item['result'] = 'installed';
        $item['message'] = $resp->getMessage();

        $pkg = $modx->getObject('transport.modTransportPackage', array('signature' => $sig));
        if ($pkg) {
            $item['installed'] = $pkg->get('installed');
            $item['state'] = $pkg->get('state');
        }
    } catch (Throwable $e) {
        $item['result'] = 'error';
        $item['error'] = $e->getMessage();
    }
    $out['results'][] = $item;
}

$ok = 0; $fail = 0;
foreach ($out['results'] as $r) { if ($r['result'] === 'installed') { $ok++; } else { $fail++; } }
$out['summary'] = array('installed' => $ok, 'failed' => $fail);

echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
