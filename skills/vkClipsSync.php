<?php
// Автор: vectorserver
// skills/vkClipsSync.php — СИНХРОНИЗАЦИЯ ВИДЕООТЗЫВОВ VK в MIGX-TV
//
// Обёртка над сниппетом vkClips (создаётся на сервере). Сниппет скачивает JSON из
// assets/api/vk/clips.php (VK video.get), выкачивает превью в assets/api/vk/previews/
// и записывает MIGX-JSON в TV ресурса (по умолчанию migx_video_reviews, ресурс 1).
//
// ВАЖНО про превью: VK для части видео отдаёт ЧЁРНЫЕ кадры во всех image/first_frame.
// Сниппет проверяет яркость кадра и при чёрном (< 12) вырезает рабочий кадр из
// timeline_thumbs (спрайт-сетка) через GD.
//
// Крон-эндпоинт (HTTP): assets/api/vk/clips-sync.php?key=<SYNC_KEY>
//
// ПАРАМЕТРЫ (POST поле "p", JSON):
//   action   : "list" | "sync" (default "sync")
//   limit    : максимум видео (default 12)
//   resource : id ресурса (default 1)
//   tv       : имя TV (default migx_video_reviews)
//   auto     : подпись клиента/авто (default "KIOTO CARS")
//   dry_run  : 1 — только list (без записи)
//
// ЗАПУСК:
//   send_server.bat skills/vkClipsSync.php "{\"action\":\"list\",\"limit\":3}"
//   send_server.bat skills/vkClipsSync.php "{\"action\":\"sync\",\"limit\":12}"

$P = array();
if (isset($_POST['p'])) {
    $P = json_decode($_POST['p'], true);
    if (!is_array($P)) { throw new Exception('Некорректный JSON в параметре p: ' . json_last_error_msg()); }
}
$action = isset($P['action']) ? (string)$P['action'] : 'sync';
if (!empty($P['dry_run'])) { $action = 'list'; }

$params = array('mode' => ($action === 'list' ? 'list' : 'sync'));
if (isset($P['limit']))    { $params['limit'] = (int)$P['limit']; }
if (isset($P['resource'])) { $params['resource'] = (int)$P['resource']; }
if (isset($P['tv']))       { $params['tv'] = (string)$P['tv']; }
if (isset($P['auto']))     { $params['auto'] = (string)$P['auto']; }

$result = $modx->runSnippet('vkClips', $params);

echo json_encode(array(
    'ok' => (strpos((string)$result, 'ERROR') !== 0),
    'action' => $action,
    'result' => $result,
), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
