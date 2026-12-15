---
name: mail-route-other-types
description: Which way an email() message leaves: its own server or account, else its kind's way; every type but campaign leaves as system e-mail does, PHP mail() only when the site has nothing else
module: mail, mail_queue
---

## Which way does a message leave?
- `pg_mail_message_route($properties, $campaign_way)` (pure, `includes/fn/mail.php`): its own `smtp` (a host given) first, then its own `connection`; both take no kind and no sending service. Otherwise `pg_mail_kind_route()`.
- `pg_mail_kind_route()`: `campaign` follows `campaign_mail_way` (`mail-campaign-way.md`); every other type, known or not, is kind `system`: the account chosen for system mail, the sending service switched on, `SYSTEM_SMTP_*`, PHP `mail()` only when none is set.
- `email()` is the only sender (one `new PHPMailer`); its only caller with a type other than `system` and `campaign` is the Workspace mailbox (`ws_mail_send_properties()`, type `workspace`).

## Why?
- Owner (2026-12-15): every mail follows E-mail sending's choice (`workflow/decisions-made-product-240.md`).
- PR #15592 (issue #15562). Symptom: a mailbox answering "through the site" asked neither the system account nor `SYSTEM_SMTP_HOSTNAME`, fell to PHP `mail()` and failed as Permanent on kodpen.com while system mail left through the SMTP server; Sends warned to set up an SMTP server that was set.

## What about rows that failed before?
- Nothing is resent by itself: Retry on Sends (or the item's Send again) sends them the new way.
- The Sends warning stands only while system e-mail has no way but `mail()` (`pg_mail_transport_warning_shown($row, $site_way)`, `mail-transport-failure.md`).

## Tests?
- `tests/settings_mail_sending_fold_test.php` (`pg_mail_kind_route()`, `pg_mail_message_route()`), `tests/mail_transport_test.php` (the warning). Not run against a live SMTP server.
