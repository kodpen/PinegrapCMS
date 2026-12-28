---
name: api-connected-accounts-renewal-refused
description: Connected accounts, "Renewal refused" (TikTok Shop, #19426): a refusal with the provider's own number once the access token's time is over; the row stays active, how it is kept, shown and cleared
module: connect
---

## When does an account read "Renewal refused"?
- TikTok Shop refuses a renewal with a number and a message, never `invalid_grant`. Which numbers mean that the permission is gone is not documented, so none is listed and none is guessed.
- Architect (2026-12-25, #19426): refused with TikTok's own number while the access token's time is over, the account reads "Renewal refused" with TikTok's words and offers Connect again. While the token is still good, nothing changes on the screen's state.
- A timeout, HTTP 429 or 5xx, a busy code (`pg_tiktok_shop_retry()`) or an answer without a number is no refusal, and does not take a refusal back either.

## How is it kept, and what clears it?
- No column: `pg_connect_kept_error()` (pure) writes `renewal_refused: ` before the provider's words in `connect_accounts.last_error`. The row stays `active`, so every call that needs a token tries the renewal again.
- A good renewal and Connect again write an empty `last_error`, which clears it.
- Only a provider's own `token_request` that answers `'refused' => true` can set it; today `pg_tiktok_shop_token_request()` alone. The other providers go on as in `api-connected-accounts-renewal.md`.

## Where is it shown?
- Connections: the account's amber pill "Renewal refused", Connect again in place of Check, a row in the "Needs attention" block, and the provider's row counted under that filter (`pg_connections_screen_account_fails()`).
- `pg_connect_renewal_refused($last_error)` reads the mark, `pg_connect_error_text($last_error)` takes it off: a new screen that prints `last_error` passes it through the second.
- No bell row and no alert is sent for it.
- TikTok Shop's line under Marketplaces reads the marketplace account, not this one, so it does not change.

Tests: `tests/connect_renewal_refused_test.php`. Not tried with a live TikTok account.
Related: docs/memory/api/api-connected-accounts-renewal.md, docs/memory/api/api-connected-accounts-stopped.md
