<?php
// Автор: vectorserver
// skills/_boot.php — ОБЩИЙ ЗАПУСКОВОЙ БЛОК (копия функций дублируется в каждом навыке намеренно:
// шлюз выполняет один eval, include локальных файлов невозможен).
//
// ГЛАВНОЕ ПРАВИЛО ПРОЕКТА (приоритет операций):
//   1) Любая мутирующая операция сначала выполняется штатным процессором MODX:
//          $modx->runProcessor('resource/create', $data);
//      Процессор сам валидирует данные, вызывает нужные события (OnDocFormSave и т.п.)
//      и пишет действие в «Журнал системы управления» от имени активного API_USER.
//   2) Прямой xPDO API (newObject/save/remove) — ТОЛЬКО если подходящего процессора нет
//      или его невозможно вызвать в текущем контексте. Тогда после save()/remove()
//      ОБЯЗАТЕЛЬНЫ оба действия:
//          $modx->invokeEvent('<событие>', [...]);
//          sk_log_manager('<action>', '<classKey>', $id);
//      Иначе плагины не сработают, а действие не попадёт в журнал админки.
//
// СОГЛАШЕНИЕ ПО ПАРАМЕТРАМ (почему так):
//   PowerShell 5.1 портит двойные кавычки внутри --data-urlencode "p={\"a\":1}", поэтому
//   ОСНОВНОЙ канал параметров — обычные POST-поля без кавычек:
//       -d "type=modChunk" -d "names=head,footer" --data-urlencode "content=<div>...</div>"
//   JSON-поле "p" оставлено как ЗАПАСНОЙ канал (программные вызовы, массивы/вложенные объекты):
//       --data-urlencode 'p={"tvs":[...]}'   (в cmd.exe, не в PowerShell)
//
// Функции ниже — стандартный минимум для всех навыков. Копируй их целиком в новый навык.

// ---------- Параметры ----------

// Разбор параметров: JSON из поля p + все прямые POST-поля (кроме code/token/p).
if (!function_exists('sk_p')) {
    function sk_p() {
        global $modx;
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
        return $P;
    }
}
// Значение по ключу или исключение, если параметр обязателен и отсутствует.
if (!function_exists('sk_req')) {
    function sk_req($P, $key) {
        if (!isset($P[$key]) || (is_string($P[$key]) && trim($P[$key]) === '')) {
            throw new Exception('Обязательный параметр отсутствует: ' . $key);
        }
        return $P[$key];
    }
}
// Скаляр или null.
if (!function_exists('sk_val')) {
    function sk_val($P, $key, $def = null) {
        return isset($P[$key]) && $P[$key] !== '' ? $P[$key] : $def;
    }
}
// Список: принимает CSV-строку ("a,b,c"), JSON-массив или одно скалярное значение.
if (!function_exists('sk_list')) {
    function sk_list($v, $sep = ',') {
        if ($v === null) { return array(); }
        if (is_array($v)) { return array_values($v); }
        $v = trim((string)$v);
        if ($v === '') { return array(); }
        $j = json_decode($v, true);
        if (is_array($j)) { return array_values($j); }
        return array_map('trim', explode($sep, $v));
    }
}
// JSON-строка/массив -> массив свойств (или null).
if (!function_exists('sk_props')) {
    function sk_props($v) {
        if ($v === null || $v === '') { return null; }
        if (is_array($v)) { return $v; }
        $j = json_decode((string)$v, true);
        return is_array($j) ? $j : null;
    }
}

// ---------- Утилиты / вывод ----------

// SQL-запрос -> массив строк (в modX 2.x нет getQueryResults()/getVersion()).
// ВАЖНО: $modx->query() принимает ОДИН аргумент и не связывает ?-параметры,
// поэтому подставляем их через $modx->quote().
if (!function_exists('sk_rows')) {
    function sk_rows($sql, $args = array()) {
        global $modx;
        if (!empty($args)) {
            foreach ($args as $a) {
                $qv = (is_int($a) || is_float($a)) ? (string)$a : $modx->quote((string)$a);
                $p = strpos($sql, '?');
                if ($p === false) { break; }
                $sql = substr_replace($sql, $qv, $p, 1);
            }
        }
        $stmt = $modx->query($sql);
        return $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : array();
    }
}
// Имя таблицы по классу. ВНИМАНИЕ: xPDO getTableName() уже оборачивает имя в backticks
// (`modx_site_templates`), поэтому оборачивать повторно НЕЛЬЗЯ — SQL станет невалидным.
if (!function_exists('sk_t')) {
    function sk_t($class) {
        global $modx;
        $t = $modx->getTableName($class);
        if (!$t) { throw new Exception('Не удалось определить таблицу класса: ' . $class); }
        return $t;
    }
}
// Единый формат вывода: одна JSON-строка в конце.
if (!function_exists('sk_out')) {
    function sk_out($data) {
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}

// ---------- ПРАВИЛО ПРОЕКТА: runProcessor -> прямой API + событие + журнал ----------

// Существует ли ядерный процессор (для сторонних компонентов путь можно передать явно).
if (!function_exists('sk_processor_path')) {
    function sk_processor_path($action, $processorsPath = null) {
        $base = $processorsPath !== null
            ? rtrim($processorsPath, '/\\') . DIRECTORY_SEPARATOR
            : MODX_CORE_PATH . 'model/modx/processors/';
        $action = ltrim(str_replace('\\', '/', $action), '/');
        // В MODX 2.8.9 штатные процессоры — это *.class.php (старый *.php — резерв).
        $classFile = $base . $action . '.class.php';
        if (is_file($classFile)) { return $classFile; }
        return $base . $action . '.php';
    }
}
if (!function_exists('sk_processor_exists')) {
    function sk_processor_exists($action, $processorsPath = null) {
        return is_file(sk_processor_path($action, $processorsPath));
    }
}

// Запуск процессора с обязательной проверкой ошибок полей и общего сообщения.
// Возвращает modProcessorResponse; при ошибке бросает Exception с деталями.
if (!function_exists('sk_run_processor')) {
    function sk_run_processor($action, $data = array(), $options = array()) {
        global $modx;
        $response = $modx->runProcessor($action, $data, $options);
        if (!$response || $response->isError()) {
            $msgs = array();
            if ($response) {
                $message = $response->getMessage();
                if ($message !== '') { $msgs[] = $message; }
                foreach ((array)$response->getFieldErrors() as $fe) {
                    $field = is_object($fe) ? (isset($fe->field) ? $fe->field : '') : (isset($fe['field']) ? $fe['field'] : '');
                    $message = is_object($fe) ? (isset($fe->message) ? $fe->message : '') : (isset($fe['message']) ? $fe['message'] : '');
                    if (empty($message)) { continue; }
                    $msgs[] = (!empty($field) ? $field . ': ' : '') . $message;
                }
            }
            throw new Exception('Процессор "' . $action . '" завершился ошибкой: '
                . (implode('; ', $msgs) ?: 'без сообщения'));
        }
        return $response;
    }
}

// Запись в «Журнал системы управления» от имени активного API_USER.
// Вызывать ТОЛЬКО резервным путём: процессоры логируют действие сами.
if (!function_exists('sk_log_manager')) {
    // MODX 2.8.9: modx_manager_log не имеет itemName, сигнатура — ($action, $classKey, $objectId, $userId = null).
    function sk_log_manager($action, $classKey, $objectId) {
        global $modx;
        $userId = ($modx->user && $modx->user->get('id')) ? (int)$modx->user->get('id') : null;
        $modx->logManagerAction($action, $classKey, $objectId, $userId);
        return $userId;
    }
}

// Метаданные элементов: процессор, событие, ключ события, имя/контент поля, префикс журнала.
if (!function_exists('sk_element_meta')) {
    function sk_element_meta($class) {
        $map = array(
            'modTemplate' => array(
                'processor' => 'element/template', 'event' => 'OnTempFormSave', 'event_key' => 'template',
                'log' => 'template', 'name_field' => 'templatename', 'content_field' => 'content',
            ),
            'modChunk' => array(
                'processor' => 'element/chunk', 'event' => 'OnChunkFormSave', 'event_key' => 'chunk',
                'log' => 'chunk', 'name_field' => 'name', 'content_field' => 'content',
            ),
            'modSnippet' => array(
                'processor' => 'element/snippet', 'event' => 'OnSnipFormSave', 'event_key' => 'snippet',
                'log' => 'snippet', 'name_field' => 'name', 'content_field' => 'snippet',
            ),
            'modPlugin' => array(
                'processor' => 'element/plugin', 'event' => 'OnPluginFormSave', 'event_key' => 'plugin',
                'log' => 'plugin', 'name_field' => 'name', 'content_field' => 'plugincode',
            ),
            'modTemplateVar' => array(
                'processor' => 'element/tv', 'event' => 'OnTVFormSave', 'event_key' => 'tv',
                'log' => 'tv', 'name_field' => 'name', 'content_field' => null,
            ),
        );
        return isset($map[$class]) ? $map[$class] : null;
    }
}

// Идемпотентное сохранение элемента: сначала процессор, при его отсутствии —
// прямой API + invokeEvent + logManagerAction.
// $opts: force_direct=1, processor_data=array() (доп. свойства только для процессора).
// Для modPlugin подписки modPluginEvent синхронизируй отдельно (см. create_plugin.php).
if (!function_exists('sk_element_save')) {
    function sk_element_save($class, $name, array $fields = array(), $content = null, array $opts = array()) {
        global $modx;
        $meta = sk_element_meta($class);
        if (!$meta) { throw new Exception('sk_element_save: класс не поддерживается: ' . $class); }

        $object = $modx->getObject($class, array($meta['name_field'] => $name));
        $isNew = !$object;
        $verb = $isNew ? 'create' : 'update';
        $processorAction = $meta['processor'] . '/' . $verb;
        $logAction = $meta['log'] . '_' . $verb;

        $data = $fields;
        $data[$meta['name_field']] = $name;
        if ($content !== null && $meta['content_field']) { $data[$meta['content_field']] = $content; }
        if (!$isNew) { $data['id'] = (int)$object->get('id'); }
        if (!empty($opts['processor_data']) && is_array($opts['processor_data'])) {
            $data = array_merge($data, $opts['processor_data']);
        }
        // Для TV привязку к шаблонам страхуем отдельно (идемпотентно).
        $tvTemplates = ($class === 'modTemplateVar' && isset($opts['processor_data']['templates']))
            ? $opts['processor_data']['templates'] : null;

        // Уровень 1: штатный процессор (сам вызовет события и запишет журнал).
        if (empty($opts['force_direct']) && sk_processor_exists($processorAction)) {
            $response = sk_run_processor($processorAction, $data);
            $saved = $response->getObject();
            $id = (is_array($saved) && isset($saved['id']))
                ? (int)$saved['id']
                : ($isNew ? 0 : (int)$object->get('id'));
            if ($tvTemplates !== null && $id) { sk_link_tv($id, $tvTemplates); }
            return array('id' => $id, 'action' => $isNew ? 'created' : 'updated', 'via' => 'processor');
        }

        // Уровень 2: прямой API + обязательные событие и запись в журнал.
        if ($isNew) {
            $object = $modx->newObject($class);
            $object->set($meta['name_field'], $name);
        }
        foreach ($fields as $k => $v) { $object->set($k, $v); }
        if ($content !== null && $meta['content_field']) { $object->setContent($content); }
        if (!$object->save()) {
            throw new Exception('Прямое сохранение ' . $class . ' "' . $name . '" не удалось');
        }

        $eventData = array(
            'mode' => $isNew ? modSystemEvent::MODE_NEW : modSystemEvent::MODE_UPD,
            'id'   => $object->get('id'),
        );
        $eventData[$meta['event_key']] = &$object;
        $modx->invokeEvent($meta['event'], $eventData);
        sk_log_manager($logAction, $class, $object->get('id'));
        if ($tvTemplates !== null) { sk_link_tv((int)$object->get('id'), $tvTemplates); }

        return array('id' => (int)$object->get('id'), 'action' => $isNew ? 'created' : 'updated', 'via' => 'direct');
    }
}

// Совместимость: старый sk_element теперь тоже идёт через процессор/резервный путь.
if (!function_exists('sk_element')) {
    function sk_element($class, $pkField, $name, $fields, $content = null) {
        global $modx;
        $r = sk_element_save($class, $name, (array)$fields, $content);
        return array(
            'o'      => $modx->getObject($class, (int)$r['id']),
            'action' => $r['action'],
            'via'    => $r['via'],
        );
    }
}

// Привязка TV к шаблонам через modTemplateVarTemplate (обязательное правило проекта).
if (!function_exists('sk_link_tv')) {
    function sk_link_tv($tvId, $templateIds) {
        global $modx;
        $linked = array();
        foreach ((array)$templateIds as $tid) {
            $tid = (int)$tid;
            if (!$tid) { continue; }
            $link = $modx->getObject('modTemplateVarTemplate', array('tmplvarid' => $tvId, 'templateid' => $tid));
            if (!$link) {
                $link = $modx->newObject('modTemplateVarTemplate');
                $link->set('tmplvarid', $tvId);
                $link->set('templateid', $tid);
                $link->set('rank', 0);
                if (!$link->save()) { continue; }
            }
            $linked[] = $tid;
        }
        return $linked;
    }
}
// Транслитерация alias (в БД есть пакет translit, но своя функция не зависит от настроек).
if (!function_exists('sk_translit')) {
    function sk_translit($s) {
        $map = array('а'=>'a','б'=>'b','в'=>'v','г'=>'g','д'=>'d','е'=>'e','ё'=>'e','ж'=>'zh','з'=>'z','и'=>'i',
            'й'=>'y','к'=>'k','л'=>'l','м'=>'m','н'=>'n','о'=>'o','п'=>'p','р'=>'r','с'=>'s','т'=>'t','у'=>'u',
            'ф'=>'f','х'=>'h','ц'=>'ts','ч'=>'ch','ш'=>'sh','щ'=>'sch','ъ'=>'','ы'=>'y','ь'=>'','э'=>'e','ю'=>'yu','я'=>'ya');
        $s = mb_strtolower(trim((string)$s), 'UTF-8');
        $s = strtr($s, $map);
        $s = preg_replace('/[^a-z0-9]+/u', '-', $s);
        $s = trim($s, '-');
        return $s !== '' ? $s : 'page-' . substr(md5(uniqid('', true)), 0, 6);
    }
}
// Бережный сброс кэша: чистим только элементы, а не весь сайт (полный refresh() дорог на 2.8.9).
if (!function_exists('sk_clear_cache')) {
    function sk_clear_cache($ids = array()) {
        global $modx;
        $target = array('auto_assign' => array());
        if ($ids) { $target['resource'] = array_fill_keys($ids, array()); }
        $modx->cacheManager->refresh($target);
        return true;
    }
}
