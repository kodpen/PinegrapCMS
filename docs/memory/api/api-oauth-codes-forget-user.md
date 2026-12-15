---
name: api-oauth-codes-forget-user
description: Ending all of a person's devices (password change or reset, sign out everywhere, a blocked or deleted account) also removes their OAuth codes not yet exchanged
---

## What happens to a waiting OAuth code when a person's sessions end?
- `api_devices_revoke_user()` (`includes/api/devices.php`) calls `pg_oauth_codes_forget_user()` (`includes/oauth/server.php`) next to `api_pairings_forget_user()`: every `oauth_codes` row of that person with `used_timestamp = 0` is deleted. The token request for such a code then answers `invalid_grant` "The authorization code is not valid."
- Every path that ends a person's devices goes through `api_devices_revoke_user()`, mostly via `pg_auth_token_revoke_user()`: password change and reset, "sign out everywhere", the two-step reset in `mfa.php`, a blocked or deleted account. A new path that ends devices calls it too and gets this for free.

## Why are exchanged codes kept?
- The token endpoint reads an exchanged code (`used_timestamp > 0`) to recognise one presented again and end the connection made from it. Those rows go with the ten-minute sweep (`pg_oauth_codes_sweep()`), as before.

## Why?
- Before, a code issued in the minute before a password change or "sign out everywhere" could still be exchanged afterwards for a new connection with a 30-day refresh token.
- The statement is built by the pure `pg_oauth_codes_forget_user_sql()`; test: `test_api_devices_revoke_user_forgets_pending_oauth_codes` (`tests/api_devices_test.php`).

Related: docs/memory/api/api-oauth-server.md, docs/memory/api/api-device-sessions.md
