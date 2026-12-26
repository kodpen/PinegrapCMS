---
name: old-address-told
description: When an account's address changes, its old address is told, and its other sessions end: which doors, whose sessions, what the mail says
module: account_address_changed
---

## What happens when an account's address changes?
- When an account's address changes, its old address is told, and its other sessions end.
- One function does both: `pg_account_address_changed($user_id, $old_address, $new_address, $was_proven)` in `includes/fn/account_address_changed.php`, loaded with `require_once` where the address is written, called right after the UPDATE. It answers whether the address changed.
- `$was_proven` is `pg_email_account_proven($user_id)` read before the UPDATE: the write sets `user_email_verified_at` to 0 ([[account-email-proven]]).
- The same address in another letter case, or its domain in another spelling, is no change: no mail, no session ends, and the address stays proven.

## Which doors call it?
- `pg_account_address_confirm()`, the link's button while accounts are not disclosed ([[account-address-by-link]]).
- `email_preferences.php` (signed in), `affiliate_sign_up_form.php`, `pg_user_update()` (Edit User and `POST /users/{id}`), `pg_user_quick_update()` (the users list) and `ws_change_write_user()` (the Workspace).
- A new write of `user.user_email` calls it too: `tests/account_address_changed_test.php` looks for the writers in the code and fails for one that does not.
- Silent: an import (it changes no account's address) and the erasure of personal data (`includes/fn/privacy.php`).

## Whose sessions end?
- The change made in the account's own session: every other browser and every device of the API; the present browser stays (`pg_mfa_revoke_other_sessions()`). A change from the account's own API device keeps that device.
- Made by anybody else: all of them, pinned ones too (`pg_auth_token_revoke_user()`), as after a password change. In a "log in as" session the cookie is the operator's, so the member's browsers all end and the operator stays.
- The function sees this from the request itself; the caller says nothing about who made the change.

## What does the mail say?
- That the address of the account at this site was changed, that this address no longer belongs to it, and to write to the site if it was not them. Never the new address or a name.
- It goes to the old address only when that was proven, in the person's language ([[outside-mails-language]]); an account that opens the panel reads the panel's.
- It is queued when the general job runs, else sent at once. A mail that cannot be sent stops nothing.

Related: docs/memory/core/reset-link-revoked-on-change.md, docs/memory/core/email-address-moved.md, docs/memory/core/session-token-binding.md
