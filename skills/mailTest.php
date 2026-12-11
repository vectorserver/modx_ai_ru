<?php
// Автор: vectorserver
// skills/mailTest.php — ПРОВЕРКА ПОЧТЫ (SMTP) и тестовая отправка
//
// Отправляет тестовое письмо через MODX mail-сервис (modPHPMailer) и возвращает
// результат/ошибку. Используется для диагностики SMTP и проверки настройки email_admins.
//
// ВАЖНАЯ ЛОВУШКА: при mail_use_smtp=1 и пустом mail_smtp_auth отправка падает
// ("authentication failed"). Для SMTP с логином/паролем (BeGet и т.п.) нужен mail_smtp_auth=1.
//
// ПАРАМЕТРЫ (POST поле "p", JSON):
//   action : "config" | "send" (default "config")
//   to     : адреса получателей через запятую (по умолчанию — значение email_admins, иначе emailsender)
//   subject: тема письма
//   body   : текст письма
//   dry_run: 1 — только показать конфиг (для action=config)
//
// ЗАПУСК:
//   send_server.bat skills/mailTest.php "{\"action\":\"config\"}"
//   send_server.bat skills/mailTest.php "{\"action\":\"send\"}"

$P = array();
if (isset($_POST['p'])) {
    $P = json_decode($_POST['p'], true);
    if (!is_array($P)) { throw new Exception('Некорректный JSON в параметре p: ' . json_last_error_msg()); }
}
$action = isset($P['action']) ? (string)$P['action'] : 'config';

$config = array();
foreach (array('mail_use_smtp','mail_smtp_auth','mail_smtp_hosts','mail_smtp_port','mail_smtp_prefix','mail_smtp_user','mail_smtp_autotls','mail_charset','mail_encoding','emailsender','email_admins') as $k) {
    $v = $modx->getOption($k, null, null);
    if ($k === 'mail_smtp_pass') { continue; }
    $config[$k] = $v;
}
$config['mail_smtp_pass'] = ($modx->getOption('mail_smtp_pass', null, '') !== '') ? '(set, len=' . strlen((string)$modx->getOption('mail_smtp_pass')) . ')' : '(empty)';

if ($action === 'config') {
    echo json_encode(array('ok' => true, 'action' => 'config', 'config' => $config), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return;
}

// ---- SEND ----
$to = isset($P['to']) ? (string)$P['to'] : (string)$modx->getOption('email_admins', null, '');
if (trim($to) === '') { $to = (string)$modx->getOption('emailsender'); }
$from = (string)$modx->getOption('emailsender');
$subject = isset($P['subject']) ? (string)$P['subject'] : ('Тестовое письмо с сайта — ' . date('Y-m-d H:i:s'));
$body = isset($P['body']) ? (string)$P['body'] : ("Это тестовое письмо.\n\nОтправлено: " . date('Y-m-d H:i:s') . "\nПолучатели: " . $to);

$sent = $modx->getService('mail', 'mail.modPHPMailer');
if (!$sent) {
    echo json_encode(array('ok' => false, 'error' => 'Не удалось загрузить сервис mail'), JSON_UNESCAPED_UNICODE);
    return;
}

try {
    $modx->mail->set(modMail::MAIL_BODY, $body);
    $modx->mail->set(modMail::MAIL_FROM, $from);
    $modx->mail->set(modMail::MAIL_FROM_NAME, 'KIOTO CARS');
    $modx->mail->set(modMail::MAIL_SUBJECT, $subject);
    foreach (array_map('trim', explode(',', $to)) as $addr) {
        if ($addr !== '') { $modx->mail->address('to', $addr); }
    }
    $ok = $modx->mail->send();
    $err = $ok ? null : $modx->mail->mailer->ErrorInfo;
    $modx->mail->reset();
    echo json_encode(array(
        'ok' => (bool)$ok,
        'action' => 'send',
        'to' => $to,
        'from' => $from,
        'error' => $err,
    ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    echo json_encode(array('ok' => false, 'error' => $e->getMessage()), JSON_UNESCAPED_UNICODE);
}
