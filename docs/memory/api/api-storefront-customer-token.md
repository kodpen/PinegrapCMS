---
name: api-storefront-customer-token
description: The storefront:* scopes and the shopper's customer token (SF2): sign-in, sign-up, refresh, sign-out, password reset, who the shopper is, limits by account and address, what stays out of every log
module: password_reset_request
---

## What are the `storefront:*` scopes?
- `storefront:read`, `:cart`, `:checkout`, `:customer`: four one-level rows of `api_scope_groups()` under the picker's Storefront area. One row per scope, since a row's write brings its read; none brings another scope, `orders:*` or `customers:*`.
- Ceiling: the e-commerce right, with the shop on. A team devices session never holds one (`api_device_scopes_adjust()`); an assistant's key and the plugin are not offered `storefront:read`.

## What is a customer token? (`includes/api/storefront_session.php`)
- `cu1.<selector>.<exp>.<mac>`, one hour, stored nowhere; the MAC covers application, session and expiry. It names the shopper and holds no permission. Every use reads the `auth_tokens` row (`kind = 'customer'`) and that the account is not disabled.
- Refresh token `selector:validator`, 30 days, bound to the application. The row keeps an HMAC, not the cookie's SHA-256.
- An exchange derives the next validator from the presented one, so no column is needed: the token before is known by its successor being the row's, the time of exchange is `expires_at` minus 30 days. Within 60 s it gets the same pair, later the row is deleted.
- Never move `expires_at` of a customer row elsewhere: it is that clock.
- Ten rows a person, the least recently used gives way. `user_agent` holds the application's name, shown as "Shop application: …" on My Account and Edit User, without Lock.

## How does a handler know the shopper?
- `api_storefront_shopper()`: guest or customer, `user_id`, `contact_id`, `order_id`; a token that was sent and does not hold is 401, never a guest. `api_storefront_customer()` for a route marked `'customer_token' => true`. Never the application's owner.
- An Idempotency-Key is kept under the shopper's session (`api-storefront-idempotency-key.md`). Both tokens are recorded as null; a retry of sign-in or sign-up gets them back until the first refresh or the end of the session.

## Which website code runs?
- Sign-in: `api_auth_password_door()`, shared with `POST /auth/login`; each gives its own counters. The website asks no e-mail confirmation at sign-in, so neither does this.
- Sign-up: `pg_member_register()` with `without_browser` (no CAPTCHA, session, cookie or ad event). Taken: 409 `email_taken` or `username_taken`. While accounts are not disclosed: 202 `accepted` (`core/sign-up-by-link.md`).
- Reset: `pg_password_reset_request()` (`includes/fn/password_reset_request.php`), shared with `forgot_password.php`; 202 for every address.

## Which limits count? (`includes/api/storefront_limits.php`)
- By account or mailbox: the website's own counters (`failu`/`locku`, `mfa-u`, `pwreset-to`), one allowance for both doors. After the failures that bring the website's question: 429.
- By address: the storefront's own, per application and address: `sfi` (failed sign-ins, the website's address allowance) and `sfu` (5 sign-ups an hour). The website's address lock is untouched and the firewall is told nothing: a shop front calls from one server.
- `Pinegrap-Shopper-Address` states the shopper's address for these two only: one public address, else the calling one counts. Without it all shoppers of a front end share one allowance.
- CAPTCHA is not asked: the secret, the application's limit and `sfu` stand in; the scope's line in the picker says so.

## Why is none of this an MCP tool or given to Pinegrap AI?
- They are calls of an outside shop front with a customer's password or token: no work for an assistant, and a password is not typed to a model.

## Tests?
- `tests/api_storefront_session_test.php`, `tests/api_storefront_limits_test.php`.

Related: docs/memory/core/session-row-kind.md, docs/memory/api/api-device-sessions.md
