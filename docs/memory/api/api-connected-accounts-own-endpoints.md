---
name: api-connected-accounts-own-endpoints
description: Connect providers whose authorize page or token address is not OAuth's: the authorize_builder and token_request hooks of a provider file, and auth_denied
---

## When does a provider build its own authorize page?
- A provider file may name `'authorize_builder' => '<function>'`, called as `($provider, $app, $request)` by `pg_connect_authorize_url()` (`includes/fn/connect.php`) in place of the OAuth parameters. TikTok Shop uses it: its page takes `service_id` and `state` only.
- An empty answer means the app lacks what the page needs: `pg_connect_start()` then fails with "The … application is not set up yet" and keeps no pending state.

## When does a provider make its own token request?
- `'token_request' => '<function>'`, called as `($provider, $app, $params)` by `pg_connect_token_request()` for the code and the renewal alike, answering that function's shape (`ok`, `data` under the standard names `access_token`, `refresh_token`, `expires_in`, `scope`; `error_code`, `error`). TikTok Shop: a GET with app_key and app_secret in the query, `grant_type=authorized_code`, the answer inside `{code, data}`.
- The rest of the layer (sealing, renewal lock, `pg_connect_token_response()`) is unchanged; only `error_code` `invalid_grant` marks an account to connect again.

## What else did the layer learn?
- A redirect with `error=auth_denied` (TikTok Shop's word) is shown like `access_denied`: "The permission was not given, so nothing was connected."
