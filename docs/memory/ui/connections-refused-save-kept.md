---
name: connections-refused-save-kept
description: Connections: a refused save comes back with what was typed (never a password or token) and each refused field marked; the form is cleared after the page is drawn (#12741)
module: sms
---

## When is the Connections form cleared?
- `connections.php` reads the red/green messages first, but calls `$liveform->remove_form()` only after the service page is drawn, just before the return to the Site Settings card (`pg_connections_back_due()`).
- Before #12741 it was cleared before any page was drawn, so a page's `check_field_error()` / `get_field_value()` read an empty form: the Figma token never showed its inline mark and the SMS fields came back empty.
- A page that draws marks takes `$liveform` (`connections_figma_page()`, `connections_sms_page()`).

## What does a refused SMS provider save show?
- On Netgsm, İleti Merkezi and Twilio: the user (Account SID, API Key, User Code), the sender and Test Number come back as typed; the password field is always empty.
- `pg_sms_account_check()` calls `pg_sms_account_keep_typed()` when anything was marked: it puts those three in the session form with `assign_field_value()`, never the password, so the secret is in no session and no page.
- `pg_sms_settings_account_fields(…, $liveform)` and `pg_sms_settings_test_field($liveform)` draw a kept value over the stored one, `is-invalid` on a refused field and `$liveform->field_feedback()` below it (id `<field>-error`, named in `aria-describedby`), as Figma's token field does.
- The reasons stay in the red box at the top as well.

Tests: `tests/sms_test.php` (a real `liveform` on a session array).

Related: docs/memory/ui/connections-sms-providers-page.md
