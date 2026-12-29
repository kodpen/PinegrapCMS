---
name: mail-transport-failure
description: PHP mail() failing with no SMTP server set is permanent, stores the product sentence, sends no sender notice, and the mail queue screen warns with a link to E-mail sending
module: mail, mail_queue
---

## What was the symptom?
- Issue #3582: on a server without a working PHP `mail()` and no SMTP server (IIS, no local mail server) every queued message showed "Örnek e-posta fonksiyonu oluşturulamadı." (PHPMailer's `instantiate`, wrongly translated in `includes/phpmailer/language/phpmailer.lang-tr.php`), was tried six times, and nothing said what to do.

## How is the failure recognised?
- By structure, never by PHPMailer's text. `pg_mail_send_built($mail, &$transport_failed)` (`includes/fn/mail.php`) replaces `$mail->send()` with `preSend()` then `postSend()`. A false or an exception from `postSend()` while `$mail->Mailer === 'mail'` (no SMTP server, no connected account) is the transport failure. A `preSend()` failure and every SMTP or connected-account failure keep the old path (retried).
- The `!function_exists('mail')` branch of `email()` (its own sentence, "…the PHP mail() function is disabled.") is permanent too.

## What is recorded?
- `pg_mail_failure_outcome($error, $permanent, $transport_failed)` (`includes/fn/mail_queue.php`): for the transport failure the error is `pg_mail_transport_failure_sentence()` ("The server cannot send e-mail with PHP mail(). Set up an SMTP server in Site Settings › E-mail › How e-mail leaves."). It is permanent, with `notify` false:
  no "Email delivery failed" notice, it would go through the same broken `mail()`. Nor for an SMTP server that did not answer (`mail-refused-kept.md`). Other permanent failures keep their notice.
- The Site Log line and `pg_mail_last_error()` carry that sentence. PHPMailer's files are not edited.

## What does the queue and the panel do?
- Permanent: given up at attempt 1 (`mail-queue-permanent-errors.md`), one bell row per message, or the summary row for more than 3 in one run, as for any permanent failure.
- Ops `mail_failures` counts failed rows and rows queued again after an attempt, once per row: a row given up at once counts exactly as a retrying one did, so the alert fires at the same volume; its text is now the sentence.
- `messages_sends.php` shows one warning above the counters, with Open E-mail sending (`pg_settings_link('mail_sending', 'pgset-mail-system')`), while the newest tried row (sent, or attempts > 0) is failed with one of the two sentences, or the first one's old wording ("… in SMTP Settings.", kept for stored rows, with its translation) (`pg_mail_transport_warning_shown()`, English source or current translation). A message sent after SMTP is set up ends it. No schema change.
- The warning stands only while system e-mail has no way but PHP `mail()` (`pg_mail_way_read('system')['way']` is `mail` or `none`, the second argument): a row that failed while an account, a sending service or a server was set does not raise it (#15562; `mail-route-other-types.md`).

## How was it verified?
- `tests/mail_transport_test.php` (fake PHPMailer whose `preSend()`/`postSend()` answer as told). Not run on a live server without `mail()`.
