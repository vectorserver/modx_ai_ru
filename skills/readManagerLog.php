<?php
// Автор: vectorserver
// skills/read_manager_log.php — ЧТЕНИЕ «ЖУРНАЛА СИСТЕМЫ УПРАВЛЕНИЯ» (read-only)
//
// Назначение: проверить, что действия действительно записаны от имени API_USER
// (пользователя из url.txt). Процессоры пишут журнал сами; при резервном прямом
// API это обязан делать logManagerAction().
//
// ПАРАМЕТРЫ (обычные POST-поля):
//   user      = имя пользователя MODX (default — активный API_USER)
//   all       = 1 — показать записи всех пользователей (игнорирует user)
//   limit     = сколько последних записей вернуть (default 20, max 200)
//   action    = фильтр по action, подстрока (например resource_create)
//   class_key = фильтр по classKey (например modResource)
//   item      = фильтр по ID объекта
//   q         = подстрока в action / item
//
// ЗАПУСК (PowerShell):
//   curl.exe -s -X POST "<API_URL>" -H "X-Api-Token: <TOKEN>" -H "X-Api-User: <API_USER>" `
//     --data-urlencode "code@skills/read_manager_log.php" `
//     -d "limit=30" -d "action=resource_"

$P = array();
foreach ($_POST as $k => $v) { if ($k !== 'code' && $k !== 'token') { $P[$k] = $v; } }

$limit     = isset($P['limit']) ? min(200, max(1, (int)$P['limit'])) : 20;
$all       = !empty($P['all']);
$filterUser = isset($P['user']) ? trim((string)$P['user']) : '';
$action    = isset($P['action']) ? trim((string)$P['action']) : '';
$classKey  = isset($P['class_key']) ? trim((string)$P['class_key']) : '';
$item      = isset($P['item']) ? trim((string)$P['item']) : '';
$q         = isset($P['q']) ? trim((string)$P['q']) : '';

$currentUser = ($modx->user && $modx->user->get('username')) ? (string)$modx->user->get('username') : '';
if (!$all && $filterUser === '') { $filterUser = $currentUser; }

function ml_t($class) {
    global $modx;
    $t = $modx->getTableName($class);
    if (!$t) { throw new Exception('Не удалось определить таблицу класса: ' . $class); }
    return $t;
}
function ml_rows($sql, $args = array()) {
    global $modx;
    $st = $modx->query($sql, $args);
    return $st ? $st->fetchAll(PDO::FETCH_ASSOC) : array();
}
// В этом шлюзе связывание ?-параметров через $modx->query() не срабатывает,
// поэтому строковые фильтры подставляем только через PDO::quote().
function ml_quote($v) {
    global $modx;
    if ($modx->pdo && method_exists($modx->pdo, 'quote')) {
        return $modx->pdo->quote((string)$v);
    }
    return "'" . addslashes((string)$v) . "'";
}

$logTable  = ml_t('modManagerLog');
$userTable = ml_t('modUser');

$where = array();
if (!$all) {
    if ($filterUser === '') { throw new Exception('Не удалось определить пользователя для фильтра'); }
    $where[] = 'u.username = ' . ml_quote($filterUser);
}
if ($action !== '') { $where[] = 'l.action LIKE ' . ml_quote('%' . $action . '%'); }
if ($classKey !== '') { $where[] = 'l.classKey = ' . ml_quote($classKey); }
if ($item !== '') { $where[] = 'l.item = ' . ml_quote($item); }
if ($q !== '') {
    $where[] = '(l.action LIKE ' . ml_quote('%' . $q . '%') . ' OR l.item LIKE ' . ml_quote('%' . $q . '%') . ')';
}
$whereSql = $where ? (' WHERE ' . implode(' AND ', $where)) : '';
$fromSql = $logTable . ' l LEFT JOIN ' . $userTable . ' u ON u.id = l.user';

$totalRows = ml_rows('SELECT COUNT(*) AS cnt FROM ' . $fromSql . $whereSql);
$total = $totalRows ? (int)$totalRows[0]['cnt'] : 0;

$items = ml_rows(
    'SELECT l.id, l.occurred, l.action, l.classKey AS class_key, l.item, '
    . 'l.user, u.username '
    . 'FROM ' . $fromSql . $whereSql . ' ORDER BY l.id DESC LIMIT ' . (int)$limit
);

$summary = ml_rows(
    'SELECT l.action, COUNT(*) AS cnt FROM ' . $fromSql . $whereSql
    . ' GROUP BY l.action ORDER BY cnt DESC, l.action ASC LIMIT 50'
);

echo json_encode(array(
    'meta' => array(
        'time' => date('c'),
        'current_api_user' => $currentUser,
        'filters' => array(
            'user' => $all ? '(all)' : $filterUser,
            'all' => $all ? 1 : 0,
            'limit' => $limit,
            'action' => $action,
            'class_key' => $classKey,
            'item' => $item,
            'q' => $q,
        ),
    ),
    'summary' => array(
        'total' => $total,
        'by_action' => $summary,
    ),
    'items' => $items,
), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
