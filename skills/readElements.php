<?php
// Автор: vectorserver
// skills/read_elements.php — ДАМП СОДЕРЖИМОГО элементов (read-only)
// Нужен, чтобы писать новые чанки/шаблоны в стиле существующих и не ломать разметку/подключения.
//
// ПАРАМЕТРЫ (обычные POST-поля):
//   type  = modChunk | modTemplate | modSnippet | modPlugin | any   (default modChunk; any = искать везде)
//   names = head,header,footer,scripts   (CSV имён; для шаблонов — templatename)
//   ids   = 1,95,96                      (CSV числовых ID)
//   limit = сколько элементов вернуть (default 8)
//
// ЗАПУСК (PowerShell):
//   curl.exe -s -X POST "<API_URL>" -H "X-Api-Token: <TOKEN>" -H "X-Api-User: <API_USER>" `
//     --data-urlencode "code@skills/read_elements.php" `
//     -d "type=any" -d "names=head,footer"

$P = array();
foreach ($_POST as $k => $v) { if ($k !== 'code' && $k !== 'token') { $P[$k] = $v; } }

$type = isset($P['type']) && $P['type'] !== '' ? (string)$P['type'] : 'modChunk';
$limit = isset($P['limit']) ? max(1, (int)$P['limit']) : 8;

function re_list($v) {
    if ($v === null) { return array(); }
    $out = array();
    foreach (explode(',', (string)$v) as $x) { $x = trim($x); if ($x !== '') { $out[] = $x; } }
    return $out;
}

$names = re_list(isset($P['names']) ? $P['names'] : null);
$ids = re_list(isset($P['ids']) ? $P['ids'] : null);
if (!$names && !$ids) { throw new Exception('Нужно передать names или ids'); }

$classes = ($type === 'any')
    ? array('modChunk', 'modTemplate', 'modSnippet', 'modPlugin')
    : array($type);
$nameField = function ($class) { return $class === 'modTemplate' ? 'templatename' : 'name'; };

$items = array();
foreach ($classes as $class) {
    foreach ($ids as $id) {
        $o = $modx->getObject($class, (int)$id);
        if (!$o) { continue; }
        $items[] = array(
            'class' => $class, 'id' => $o->get('id'),
            'name' => $o->get($nameField($class)),
            'category' => $o->get('category'), 'namespace' => $o->get('namespace'),
            'static' => $o->get('static'), 'static_file' => $o->get('static_file'),
            'content' => $o->getContent(),
        );
    }
    foreach ($names as $name) {
        $o = $modx->getObject($class, array($nameField($class) => $name));
        if ($o) {
            $items[] = array(
                'class' => $class, 'id' => $o->get('id'), 'name' => $name,
                'category' => $o->get('category'), 'namespace' => $o->get('namespace'),
                'static' => $o->get('static'), 'static_file' => $o->get('static_file'),
                'content' => $o->getContent(),
            );
        } elseif ($type === 'any') {
            $items[] = array('class' => $class, 'name' => $name, 'missing' => true);
        } else {
            $items[] = array('class' => $class, 'name' => $name, 'missing' => true);
        }
    }
}

echo json_encode(array(
    'found' => count($items),
    'truncated' => count($items) > $limit,
    'items' => array_slice($items, 0, $limit),
), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
