---
name: waf-signed-form
description: A form whose sender proves itself is left out of the signature scan (waf_form_is_signed()): Twilio's signed SMS, and a form with the valid key of the flow it starts
module: sms_inbox
---

## What was the symptom?
- Twilio posts a customer's SMS to `sms_webhook.php` as a form, so the scan judged the customer's words before the signature was checked. "<script>" in a message was a 403, and the sixth in ten minutes banned Twilio's address: every reply, STOP included, was then refused (#17723).

## What happens now?
- `waf_collect_targets()` leaves `$_POST` out when `waf_form_is_signed()` says so: the running script is in `waf_signed_form_scripts()` and its check function returns true. For Twilio that is `pg_sms_webhook_signed()` (`includes/fn/sms_inbox.php`), which `pg_sms_webhook_receive()` uses too.
- Only a signature that verifies opens it, never the script's name, an address or a header. Unsigned, changed, over 64 KB, with a field that is a list, or with the account off: scanned, refused and counted as any form; a harmless text without the signature is 401 and an offence.
- The query string, the cookies and the headers are scanned all the same: the signature covers the form alone.

## What of a form sent to a flow's web address?
- `flow_start.php` with the flow's valid key (address or `X-Flow-Key`): its fields are left out of the scan (`ws_flow_web_form_keyed()`, `includes/workspace/flow_web_keyed.php`, #22634). A form service's customer text was refused and counted against the service. The key is enough: its holder may send the same words as JSON, which the scan never reads.
- The flow must take calls now (live, its live version starting with the web box) and the key is compared in constant time. The form has a length of at most 64 KB and no field that is a list. Anything less is scanned, refused and counted as any form; a wrong key is an offence as before.
- Rate limits, bans and sizes are untouched; the query string, cookies and headers are scanned.

## How is another provider added?
- A webhook that reads a raw JSON body needs nothing: the scan never sees it (confirmed 1, 2026-12-28). One that gets a form adds its row to `waf_signed_form_scripts()`: the file and a function that verifies the signature itself. `waf.php` loads the file only for that script, at the init stage.

## How was it verified?
- `tests/waf_flow_form_test.php`; sandbox, Block mode: twelve forms with the key 201, a tag planted in one shown as text in the channel.
- `tests/waf_signed_form_test.php` (a process of its own, a made-up token). Sandbox, Block mode: eight such signed messages in a row were 200; unsigned, 403 and a ban after six. No real Twilio account.
- On a sandbox wait three seconds after changing a PHP file: opcache answers with the old one for two.

Related: docs/memory/platform/sms-incoming.md, docs/memory/waf/request-inspection-hunt.md
