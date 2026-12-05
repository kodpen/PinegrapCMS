---
name: bug-hunt-areas-mailbox-add
description: Bug hunt of Site Settings › E-mail › Mailboxes › Add a mailbox, the three-step sheet (2026-12-05, #13655): five faults fixed, what read clean
---

## Which area and files?
- The Add a mailbox sheet (Choose, Sign in, Details): `includes/workspace/mail_add.php`, the save in `includes/settings/mailboxes.save.php`, the return in `includes/settings/mailboxes.php`; tests `tests/workspace_mail_add_test.php`. Hunted in PR #13655 `[iş] Bug hunt: Add a mailbox sheet`.

## What was fixed?
- Return in any field of `settings_mailboxes.php` pressed the first mailbox's Remove mailbox, behind its confirm only: the drawers stand before the settings form and their `form=` buttons came first in tree order. A nameless submit now stands before them (`ui/return-key-default-button.md`).
- Return in a field of the sheet was a plain Site Settings save: nothing of the new box stored, the sheet closed. It presses the step's own fill now.
- No server after a typed server kept that server: Finish refused "Enter the password for this server and user." on a field of the skipped Sign in step. Another starting point kept it too (Gmail's app password tested the other server). Continue clears it.
- Return in a stored box's drawer, once no longer Remove mailbox, would be the plain save that reads no box; it presses that drawer's Save (`ws_mail_settings_script()`).
- Add a mailbox opened by hand removed the result line, so the waiting row's Continue opened Details without "<address> connected"; hidden and shown again now.

## What read clean?
- The pending state (30 minutes, opened once, the waiting row, Discard), the kept password only for the same server and user, Finish's password, the return's account checks (site's, provider, `mail_read`), the fields never carrying the secret, a refused field showing its step.
- Checked in Chromium on small pages built from the sheet's script; the panel itself was not opened (no sandbox).

## What was left?
- With No server the step line still marks Sign in done.
