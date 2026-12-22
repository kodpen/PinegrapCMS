---
name: waf-signed-form
description: A customer's SMS Twilio posts as a form was refused by the signature scan and banned Twilio's address: a form whose provider signature verifies is left out of the scan (waf_form_is_signed())
module: sms_inbox
---

## What was the symptom?
- Twilio posts a customer's SMS to `sms_webhook.php` as a form, so the scan judged the customer's words before the signature was checked. "<script>" in a message was a 403, and the sixth in ten minutes banned Twilio's address: every reply, STOP included, was then refused (#17723).

## What happens now?
- `waf_collect_targets()` leaves `$_POST` out when `waf_form_is_signed()` says so: the running script is in `waf_signed_form_scripts()` and its check function returns true. For Twilio that is `pg_sms_webhook_signed()` (`includes/fn/sms_inbox.php`), which `pg_sms_webhook_receive()` uses too.
- Only a signature that verifies opens it, never the script's name, an address or a header. Unsigned, changed, over 64 KB, with a field that is a list, or with the account off: scanned, refused and counted as any form; a harmless text without the signature is 401 and an offence.
- The query string, the cookies and the headers are scanned all the same: the signature covers the form alone.

## How is another provider added?
- A webhook that reads a raw JSON body needs nothing: the scan never sees it. One that gets a form adds its row to `waf_signed_form_scripts()`: the file and a function that verifies the signature itself. `waf.php` loads the file only for that script, at the init stage.

## How was it verified?
- `tests/waf_signed_form_test.php` (a process of its own, a made-up token). Sandbox, Block mode: eight such signed messages in a row were 200; unsigned, 403 and a ban after six. No real Twilio account.
- On a sandbox wait three seconds after changing a PHP file: opcache answers with the old one for two.

Related: docs/memory/platform/sms-incoming.md, docs/memory/waf/request-inspection-hunt.md
