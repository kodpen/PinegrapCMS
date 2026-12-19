---
name: mail-one-account-hunt
description: Bug hunt of the one Google or Microsoft mail account (mail_accounts.php): a box refuses an account of another provider; what read clean
module: mail_accounts
---

## What was fixed?
- A Gmail mailbox could be saved with a Microsoft account, and a Microsoft 365 mailbox with a Google one: the box's "Connected account" select lists every reading account and every site sending account. Reading then asked the wrong provider for its IMAP token and the box was never read; a Google sending account chosen for a Microsoft box even offered Allow reading mail for Google.
- Now the box's save refuses it on the account select, before Allow reading mail is asked for: "… is not a Google account: a Gmail mailbox reads with a Google account, or with an app password." / "… is not a Microsoft account: a Microsoft 365 mailbox reads with a Microsoft account." (`pg_mail_box_account_mismatch()`, called by `ws_mail_box_save_check()`).
- A box on another server or with no service takes no account since the token fix (`mail-account-token-hosts.md`); the select now shows only the accounts the box's service reads with.

## What read clean?
- Connecting the same account from both tabs: `pg_connect_finish()` finds the row by provider, owner and external id and merges the purposes; Google's `include_granted_scopes` keeps the earlier grants, so Backups on the same row keeps working.
- How e-mail leaves: `pg_mail_way_post()` and `pg_mail_campaign_way_post()` check the account's provider; a non-account way clears the stored account; `pg_mail_settings_save()` keeps only a site account that sends (`user_id` is an int in `pg_connect_account_public()`).
- An account disconnected or revoked at the provider: `pg_mail_connection()` drops it, the box select keeps "An account no longer connected", and a non-active account shows "(connect again)".
- Disconnect's and Remove mailbox's sentences (`pg_mail_account_disconnect_confirm()`, `pg_mail_box_remove_kept()`) and their Turkish read right; Allow reading mail's forms are printed on the only screen that draws the box form (Site Settings › E-mail › Mailboxes) for Designer and Manager.

## What was left?
- No screen was opened: the fix is a save refusal.
