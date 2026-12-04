<?php
// Автор: vectorserver
// skills/search.php — ПОИСК РЕСУРСОВ И ЭЛЕМЕНТОВ (modSearchProcessor)
//
// Штатный процессор search/search, который ищет по:
//   - ресурсам (pagetitle, alias, longtitle, description, content)
//   - чанкам, сниппетам, шаблонам, ТВ
//   - пользователям
//
// ПАРАМЕТРЫ (POST поле "p", JSON):
//   query      : поисковый запрос (обязательно)
//   type       : "resource" | "template" | "tv" | "chunk" | "snippet" | "plugin" | "user"
//                или CSV несколько типов (default "resource")
//   limit      : макс. результатов (default 50)
//   published  : 1/0 — только опубликованные (default 1)
//   search_in_content : 1/0 — искать в контенте (default 0)
//   search_in_title : 1/0 — искать в заголовке (default 1)
//
// ЗАПУСК:
//   curl.exe -s -X POST "<API_URL>" -H "X-Api-Token: <TOKEN>" -H "X-Api-User: <API_USER>" `
//     --data-urlencode 'p={"query":"товар","type":"resource"}'
//   curl.exe -s -X POST "<API_URL>" -H "X-Api-Token: <TOKEN>" -H "X-Api-User: <API_USER>" `
//     --data-urlencode 'p={"query":"header","type":"chunk,template"}'

$P = array();
if (isset($_POST['p'])) {
    $P = json_decode($_POST['p'], true);
    if (!is_array($P)) { throw new Exception('Некорректный JSON в параметре p: ' . json_last_error_msg()); }
}

$query = isset($P['query']) ? (string)$P['query'] : '';
if ($query === '') { throw new Exception('Обязателен параметр query'); }

$type = isset($P['type']) ? (string)$P['type'] : 'resource';
$limit = isset($P['limit']) ? (int)$P['limit'] : 50;
$published = isset($P['published']) ? (bool)$P['published'] : true;
$searchInContent = isset($P['search_in_content']) ? (bool)$P['search_in_content'] : false;
$searchInTitle = isset($P['search_in_title']) ? (bool)$P['search_in_title'] : true;

// ---- Утилиты ----
function sr_run_processor($action, $data) {
    global $modx;
    $resp = $modx->runProcessor($action, $data);
    if (!$resp || $resp->isError()) {
        $msgs = array();
        if ($resp) {
            if ($resp->getMessage() !== '') { $msgs[] = $resp->getMessage(); }
            foreach ((array)$resp->getFieldErrors() as $fe) {
                $field = is_object($fe) ? (isset($fe->field) ? $fe->field : '') : (isset($fe['field']) ? $fe['field'] : '');
                $message = is_object($fe) ? (isset($fe->message) ? $fe->message : '') : (isset($fe['message']) ? $fe['message'] : '');
                if (!empty($message)) { $msgs[] = (!empty($field) ? $field . ': ' : '') . $message; }
            }
        }
        throw new Exception('Процессор "' . $action . '" завершился ошибкой: ' . (implode('; ', $msgs) ?: 'без сообщения'));
    }
    return $resp;
}

// ---- Парсим типы ----
$types = array();
if (is_array($type)) { $types = $type; }
else { $types = array_map('trim', explode(',', (string)$type)); }

$data = array(
    'query' => $query,
    'limit' => $limit,
    'published' => $published,
    'search_in_content' => $searchInContent,
    'search_in_title' => $searchInTitle,
);
foreach ($types as $t) {
    $data['type_' . $t] = true;
}

try {
    $resp = sr_run_processor('search/search', $data);
    $out = $resp->getResponse();
    $results = isset($out['results']) ? (array)$out['results'] : array();
    $total = isset($out['total']) ? (int)$out['total'] : count($results);
    echo json_encode(array('ok' => true, 'action' => 'search', 'query' => $query, 'total' => $total, 'count' => count($results), 'results' => $results), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    echo json_encode(array('ok' => false, 'error' => $e->getMessage()), JSON_UNESCAPED_UNICODE);
}
