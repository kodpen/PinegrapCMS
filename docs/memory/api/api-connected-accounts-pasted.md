---
name: api-connected-accounts-pasted
description: Connected accounts made from a pasted refresh token ('connect_by' => 'refresh_token', Amazon): the form in the provider's drawer, pg_connect_paste(), paste_identity, what the redirect path refuses
---

## What is a pasted connection?
- A provider whose accounts are authorized in its own console by their owner, with no consent page (Amazon's private application), says `'connect_by' => 'refresh_token'` (`pg_connect_pasted()`). It has no `authorize_url` and no return address; the application form hides the redirect address.
- Other providers leave it out and work as before.

## How is it connected?
- The provider's drawer on Connections shows a Refresh token password field with Connect in place of the Connect button (`connections_paste_form()`); it posts to `connect.php` with `pg_connect_start_fields()` and `refresh_token`, and comes back to `connections.php#connections-<provider>`.
- `pg_connect_paste()` (`includes/fn/connect.php`): seal key, purpose, application ready; the token trimmed and checked (`pg_connect_pasted_token()`: printable ASCII, no space, at most 2,048); a `refresh_token` grant at once; the answer's refresh token, else the pasted one, is kept.
- The account it names is the provider's `paste_identity` function's answer for the access token (`ok`, `id`, `label`, `error`), else one account per owner (`account`). The row is written by `pg_connect_save_account()`, the code shared with `pg_connect_finish()`: a paste for an account already connected replaces its token, so the same field connects it again.
- `pg_connect_start()` refuses a pasted provider ("Paste a refresh token in the … panel of the Connections list"), so a Connect again button elsewhere leads there.

## What stays as for every connection?
- Renewal, Check, Disconnect and `pg_connect_access_token()` are unchanged. Built in AZ1 of `plans/sales-channels-global.md` (`commerce/amazon-connection.md`).
