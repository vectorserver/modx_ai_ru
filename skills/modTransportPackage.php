<?php
// Автор: vectorserver
// skills/install_package.php — скачивание и установка пакета из репозитория (провайдера) MODX.
// Идемпотентно: уже установленный пакет не переустанавливается (только отчёт).
// Скачивание — штатным методом провайдера `$provider->transfer()` (то же, что делает
// процессор `workspace/packages/rest/download`), установка — штатным процессором
// `workspace/packages/install` (валидация, события, запись в журнал).
//
// ПАРАМЕТРЫ (обычные POST-поля):
//   signature = точная подпись пакета, напр. pdotools-2.14.0-pl (обязательно)
//   provider  = имя или числовой id провайдера (по умолчанию modstore.pro)
//   dry_run   = 1 — только показать план, ничего не скачивать и не ставить
//
// ЗАПУСК (PowerShell):
//   curl.exe -s -X POST $API_URL -H "X-Api-Token: $API_TOKEN" -H "X-Api-User: $API_USER" `
//     --data-urlencode "code@skills/install_package.php" `
//     -d "signature=pdotools-2.14.0-pl" -d "provider=modstore.pro" -o request.json

$ip_P = array();
foreach ($_POST as $ip_k => $ip_v) { if ($ip_k === 'code' || $ip_k === 'token' || $ip_k === 'p') { continue; } $ip_P[$ip_k] = $ip_v; }

$ip_sig = isset($ip_P['signature']) ? trim((string)$ip_P['signature']) : '';
if ($ip_sig === '') { throw new Exception('Обязательный параметр отсутствует: signature'); }
$ip_providerKey = isset($ip_P['provider']) && trim((string)$ip_P['provider']) !== '' ? trim((string)$ip_P['provider']) : 'modstore.pro';
$ip_dry = !empty($ip_P['dry_run']);

@set_time_limit(0);

// ---------- Провайдер ----------
if (ctype_digit((string)$ip_providerKey)) {
    $ip_provider = $modx->getObject('transport.modTransportProvider', (int)$ip_providerKey);
} else {
    $ip_provider = $modx->getObject('transport.modTransportProvider', array('name' => $ip_providerKey));
}
if (!$ip_provider) {
    throw new Exception('Провайдер "' . $ip_providerKey . '" не найден. Сначала добавьте его навыком add_provider.php');
}

$ip_out = array(
    'signature' => $ip_sig,
    'provider' => $ip_provider->get('name'),
    'provider_id' => (int)$ip_provider->get('id'),
);

// ---------- Уже установлен? ----------
/** @var modTransportPackage $ip_pkg */
$ip_pkg = $modx->getObject('transport.modTransportPackage', array('signature' => $ip_sig));
$ip_installed = $ip_pkg && $ip_pkg->get('installed') && $ip_pkg->get('installed') !== '0000-00-00 00:00:00';

if ($ip_installed) {
    $ip_out['action'] = 'already_installed';
    $ip_out['installed'] = $ip_pkg->get('installed');
    $ip_out['package_name'] = $ip_pkg->get('package_name');
    $ip_out['version'] = $ip_pkg->get('version_major') . '.' . $ip_pkg->get('version_minor') . '.' . $ip_pkg->get('version_patch') . '-' . $ip_pkg->get('release');
    echo json_encode($ip_out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return;
}

if ($ip_dry) {
    $ip_out['action'] = 'dry_run';
    $ip_out['downloaded'] = (bool)$ip_pkg;
    $ip_out['plan'] = $ip_pkg ? 'install_already_downloaded_package' : 'download_then_install';
    echo json_encode($ip_out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return;
}

// ---------- Скачивание ----------
if (!$ip_pkg) {
    $ip_pkg = $ip_provider->transfer($ip_sig);
    if (!$ip_pkg) {
        throw new Exception('Не удалось скачать пакет "' . $ip_sig . '" с провайдера "' . $ip_provider->get('name') . '"');
    }
    $ip_out['download'] = 'done';
    // Кэш объектов мог сохранить отсутствие записи — перечитываем.
    $ip_pkg = $modx->getObject('transport.modTransportPackage', array('signature' => $ip_sig));
    if (!$ip_pkg) {
        throw new Exception('Пакет "' . $ip_sig . '" скачан, но запись в modTransportPackage не найдена');
    }
} else {
    $ip_out['download'] = 'already_downloaded';
}

// ---------- Установка штатным процессором ----------
$resp = $modx->runProcessor('workspace/packages/install', array('signature' => $ip_sig));
if (!$resp) {
    throw new Exception('Процессор workspace/packages/install не вернул ответ');
}
if ($resp->isError()) {
    throw new Exception('Ошибка установки "' . $ip_sig . '": ' . $resp->getMessage() . ' | '
        . json_encode($resp->getFieldErrors(), JSON_UNESCAPED_UNICODE));
}
$ip_out['processor_message'] = $resp->getMessage();

// ---------- Проверка ----------
$ip_pkg = $modx->getObject('transport.modTransportPackage', array('signature' => $ip_sig));
if (!$ip_pkg) {
    throw new Exception('После установки пакет "' . $ip_sig . '" не найден');
}
$ip_out['action'] = 'installed';
$ip_out['installed'] = $ip_pkg->get('installed');
$ip_out['package_name'] = $ip_pkg->get('package_name');
$ip_out['version'] = $ip_pkg->get('version_major') . '.' . $ip_pkg->get('version_minor') . '.' . $ip_pkg->get('version_patch') . '-' . $ip_pkg->get('release');

$ip_ns = $ip_pkg->get('package_name') === 'pdoTools' ? 'pdotools' : strtolower($ip_pkg->get('package_name'));
$ip_out['namespace'] = $modx->getObject('modNamespace', array('name' => $ip_ns)) ? 'yes' : 'no';

echo json_encode($ip_out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
