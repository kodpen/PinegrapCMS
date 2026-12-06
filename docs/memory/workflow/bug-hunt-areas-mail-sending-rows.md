---
name: bug-hunt-areas-mail-sending-rows
description: Bug hunt of Site Settings › E-mail sending's folded rows (PR #13888): the campaign job switch read as the job reads it, an account way beside a service that cannot send, what read clean
module: mail_sending_rows
---

## What was the area?
- `includes/fn/mail_sending_rows.php` and the rows it builds in `includes/settings/mail_sending.php` and `.save.php` (`ui/settings-mail-sending-rows.md`). The sending domain health was hunted before (`bug-hunt-areas-mail-domain-health.md`) and left out. Tests: `tests/mail_sending_rows_hunt_test.php`.

## What did it fix?
- Campaign mail's switch read only `true` or `'true'`; the job (`email_campaign_job_enabled()`) also runs on `1`, `'1'` and `'TRUE'`. Such a site saw the job off while it sent, and the next save wrote it off, or beside an unquoted `1` added a second define PHP ignored. The switch reads `email_campaign_job_enabled()`; the save writes one boolean define (`pg_mail_settings_job_define()`).
- Choosing a Google or Microsoft account kept a switched-on sending service that could not send (incomplete, key unreadable); its save marked the service's missing field in the hidden "A sending service" pane and refused the account. Now only a service that sends is kept (`pg_mail_way_kept_service()`).

## What read clean?
- The passwords: never drawn back, the hidden panes post the stored host and port so an empty box keeps the password; the kept-password refusal.
- The test e-mail: sent on the pane read after a redirect or the dialog's re-read, never in the posting request; the flag set only after a successful save; the result kept in `mail_test_last`.
- `pg_mail_way_read()` against `email()`'s order and `pg_mail_kind_route()`; the leaves line and pills; the campaign way's store-nothing rule; the account selects (one enabled, so one account posted); the sheet script scoped to its drawer; `pg_email_save_parts()` never running the sending save without its cards.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/ui/settings-mail-sending-rows.md
