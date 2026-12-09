---
name: bug-hunt-areas-mail-accounts
description: Bug hunt of the connected mail accounts of Site Settings › E-mail (fn/mail_accounts.php, 2026-12-08): Disconnect now names the account's other features, what read clean, what was left
module: mail_accounts
---

## What was read?
- `includes/fn/mail_accounts.php` and its callers: E-mail sending's account selects (`fn/mail_sending_rows.php`), the save (`fn/mail_settings.php`), `pg_mail_connection()` and `pg_mail_kind_route()` in `fn/mail.php`, the Mailboxes tab (`workspace/mail_settings.php`), `mail_add.php`, the two Disconnect buttons of `connections.php`, `pg_connect_save_account()` in `fn/connect.php`.

## What was fixed?
- Disconnect of an account that serves mail and something else (a Google account connected for e-mail and for Backups is one row) named only the mail uses, so Backups stopped unannounced. It now adds ", and every other feature that uses it stops too," (`pg_mail_account_other_purposes()`, `api/mail-one-account.md`). Test: `test_mail_accounts_disconnect_names_other_features_too`.

## What read clean?
- Purposes a row keeps when another is added: `pg_connect_save_account()` merges purposes and scopes on the row of the same provider, owner and `external_id`, so the same provider account is on two rows only for two owners (the site's and a person's).
- Kinds named by Disconnect and Remove mailbox: a system or campaign way other than an account clears its stored account (`pg_mail_way_post()`, `pg_mail_campaign_way_post()`), so no stale account is named.
- A token that expired or was revoked: the selects say "Connect again" / "(connect again)"; Allow reading mail on such an account reconnects the same row.
- Escaping: labels go through `h()` in options and buttons; Disconnect's text is `h()` in `data-confirm` and shown with `window.confirm()`.

## What was left, and why?
- No `mail-accounts` role slug exists in the code; access is the screens' own (connect.php is the manager's, Allow reading mail is shown below manager as a line).
- A switched-off box is still named as "stops being read" by Disconnect: harmless wording, left.
