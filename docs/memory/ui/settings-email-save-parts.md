---
name: settings-email-save-parts
description: E-mail's save runs one tab per post (pg_email_save_parts()); a test-only post says no "saved" line; Password missing; the notice goes on a tab change (#12696)
module: email_settings_tabs
---

## Which tab's save does a post run?
- Both tabs are one form. `pg_email_save_parts($tabs, $_POST)` (`includes/fn/email_settings_tabs.php`) picks the save.
- A post naming a Mailboxes action (`pg_email_mailbox_actions()`: `ws_mail_box_save`, `ws_mail_add_test`, `ws_mail_test`, `ws_mail_switch`, `ws_mail_remove`, `ws_mail_eml`, `ws_mail_allow`, `ws_mail_rule_add`, `ws_mail_rule_delete`, `ws_mail_add_discard`) runs `mailboxes.save.php` alone; any other post runs `mail_sending.save.php` alone when `email_sending_tab` was posted. A tab outside the reader's gate never runs.
- Why: the sending save writes every field of its cards from what the page held. Until #12696 a mailbox's Finish, Test connection, Turn off, Remove, Allow again and the rule buttons ran it too, which with the stale `config.php` (`core/config-file-opcache.md`) blanked the sending settings.

## When is "The Site Settings have been saved." said?
- Only when a setting was written. A save module that stored nothing calls `pg_settings_stored_nothing(true)` (`includes/settings/registry.php`); `pg_settings_saved_line()` is then '' and `screen.php`, `pg_settings_apply()` write no Site Log or audit line.
- Callers: Add a mailbox's Test connection (adds "The mailbox is not saved yet: finish the last step."), a stored box's Test connection posted alone, the waiting box's Discard.
- The other test buttons of Site Settings save first and then test (Save and send a test, the time stamp authority, object storage, remote backup, the Fediverse lookup): their "saved" line is true.
- The dialog's toast (`confirmSave()`) drops the last notice only when it is the general line, so a test's sentences all show.

## What do the pills say after a save?
- A server and a user name stored without a password: "Password missing" (amber) on the E-mail sending tab and on How e-mail leaves (`pg_mail_settings_missing()`), not "Not set up" as before the save.

## What happens to the page's notice on a tab change?
- A person's click or arrow key onto the other tab removes `#content .software_notice`; the reveal of the tab the address names after a save keeps it. The dialog has a toast instead.

Tests: `tests/settings_email_tabs_test.php`, `tests/settings_mail_sending_fold_test.php`.

Related: docs/memory/ui/settings-email-tabs.md, docs/memory/workspace/mail-add-waiting.md
