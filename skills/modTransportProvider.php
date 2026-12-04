<?php
// Автор: vectorserver
// skills/add_provider.php — идемпотентное добавление/проверка репозитория (провайдера пакетов) MODX.
// Read-write: при отсутствии провайдера создаёт его штатным процессором `workspace/providers/create`,
// при наличии — при необходимости обновляет `workspace/providers/update`, затем проверяет связь `verify()`.
//
// ПАРАМЕТРЫ (обычные POST-поля):
//   name        = имя провайдера            (по умолчанию modstore.pro)
//   service_url = URL сервиса               (по умолчанию https://modstore.pro/extras/)
//   description = описание                  (необязательно)
//   username    = логин на сервисе          (необязательно)
//   api_key     = ключ API сервиса          (необязательно)
//
// ЗАПУСК (PowerShell):
//   curl.exe -s -X POST $API_URL -H "X-Api-Token: $API_TOKEN" -H "X-Api-User: $API_USER" `
//     --data-urlencode "code@skills/add_provider.php" `
//     -d "name=modstore.pro" -d "service_url=https://modstore.pro/extras/" -o request.json

$ip_P = array();
foreach ($_POST as $ip_k => $ip_v) { if ($ip_k === 'code' || $ip_k === 'token' || $ip_k === 'p') { continue; } $ip_P[$ip_k] = $ip_v; }

$ip_name = isset($ip_P['name']) && trim((string)$ip_P['name']) !== '' ? trim((string)$ip_P['name']) : 'modstore.pro';
$ip_url  = isset($ip_P['service_url']) && trim((string)$ip_P['service_url']) !== '' ? trim((string)$ip_P['service_url']) : 'https://modstore.pro/extras/';
$ip_desc = isset($ip_P['description']) ? trim((string)$ip_P['description']) : 'ModStore — репозиторий дополнений MODX';

$ip_out = array('name' => $ip_name, 'service_url' => $ip_url);

/** @var modTransportProvider $ip_provider */
$ip_provider = $modx->getObject('transport.modTransportProvider', array('name' => $ip_name));
$ip_isNew = !$ip_provider;

if ($ip_isNew) {
    $data = array(
        'name' => $ip_name,
        'description' => $ip_desc,
        'service_url' => $ip_url,
        'username' => isset($ip_P['username']) ? (string)$ip_P['username'] : '',
        'api_key' => isset($ip_P['api_key']) ? (string)$ip_P['api_key'] : '',
        'active' => 1,
        'priority' => 10,
    );
    $resp = $modx->runProcessor('workspace/providers/create', $data);
    if (!$resp || $resp->isError()) {
        $msg = $resp ? $resp->getMessage() : 'нет ответа процессора';
        $errs = $resp ? json_encode($resp->getFieldErrors(), JSON_UNESCAPED_UNICODE) : '';
        throw new Exception('Не удалось создать провайдера "' . $ip_name . '": ' . $msg . ' ' . $errs);
    }
    $ip_provider = $modx->getObject('transport.modTransportProvider', array('name' => $ip_name));
    $ip_out['action'] = 'created';
} else {
    $data = array('id' => (int)$ip_provider->get('id'));
    $changed = false;
    if ($ip_provider->get('service_url') !== $ip_url) { $data['service_url'] = $ip_url; $changed = true; }
    if (isset($ip_P['username']) && $ip_provider->get('username') !== (string)$ip_P['username']) { $data['username'] = (string)$ip_P['username']; $changed = true; }
    if (isset($ip_P['api_key']) && $ip_provider->get('api_key') !== (string)$ip_P['api_key']) { $data['api_key'] = (string)$ip_P['api_key']; $changed = true; }
    if (!$ip_provider->get('active')) { $data['active'] = 1; $changed = true; }
    if ($changed) {
        $resp = $modx->runProcessor('workspace/providers/update', $data);
        if (!$resp || $resp->isError()) {
            $msg = $resp ? $resp->getMessage() : 'нет ответа процессора';
            throw new Exception('Не удалось обновить провайдера "' . $ip_name . '": ' . $msg);
        }
        $ip_provider = $modx->getObject('transport.modTransportProvider', array('id' => (int)$ip_provider->get('id')));
        $ip_out['action'] = 'updated';
    } else {
        $ip_out['action'] = 'exists';
    }
}

if (!$ip_provider) {
    throw new Exception('Провайдер "' . $ip_name . '" не найден после сохранения');
}

$ip_out['id'] = (int)$ip_provider->get('id');
$ip_out['active'] = (int)$ip_provider->get('active');
$ip_out['verified'] = $ip_provider->verify();

echo json_encode($ip_out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
