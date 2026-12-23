---
name: api-idempotency-key
description: External API Idempotency-Key: reservation row before the write, 409 idempotency_in_progress on an overlapping retry, errors give the key back, 300 s stale take-over, secrets kept out of the record
---

## What does an Idempotency-Key do on a write?
- `includes/api/idempotency.php`, called from `includes/api/bootstrap.php` for every POST/PUT/PATCH/DELETE that is not a dry run. The key is stored per application (`api_idempotency`, unique on `app_id, idem_key`); a device session's key is hashed with the device id (`api_idempotency_scoped_key()`).
- The column compares without case and accents, so `api_idempotency_column_key()` (`includes/api/idempotency_key.php`, PR #19110) keeps a key of `a-z0-9_-` as sent and any other as its SHA-256. Before, a key that differed only in case got the other call's answer, and its order was never made.
- The fingerprint is the method, the path and the parsed input (`api_idempotency_hash()`), with a form file part's name, size and SHA-256 (`api_idempotency_input()`). Input JSON cannot write (bytes that are not UTF-8) is taken as `serialize()` text (`api_idempotency_input_text()`, `api-response-json-encoding.md`).

## Why is a row written before the write runs?
- Before PR #946 (issue #817) the record was written only after the write had answered, so a client that timed out and retried while the first request was still running found nothing and applied the write again (six overlapping bulk stock calls under one key: six decrements).
- Now `api_idempotency_replay()` inserts a reservation (`status_code = 0`, `response` NULL) with `INSERT IGNORE`; the unique key lets exactly one attempt in. A successful answer is written onto that row (`api_idempotency_store()`), an answer of 400 or more deletes it (`api_idempotency_forget()`), and a request that ends without `api_send()` (fatal error) deletes it at shutdown (`api_idempotency_release()`).

## What does an overlapping retry get?
- `api_idempotency_decision($row, $hash, $now)` (pure, `tests/api_idempotency_test.php`): no row → run; same fingerprint, finished → replay with `Idempotent-Replay: true`; other fingerprint → 409 `idempotency_key_reused`; same fingerprint, still `status_code = 0` → 409 `idempotency_in_progress` with `Retry-After: 1`.
- A reservation older than `api_idempotency_pending_ttl()` (300 s) is stale: the next attempt takes it over with a conditional UPDATE and runs.
- `status_code = 0` is never a recorded answer; nothing in the schema changed (the column has always been `SMALLINT UNSIGNED DEFAULT 0`).

## How does a route keep a secret out of the record?
- `'idempotency_redact' => array('url')` on the route: those top-level answer fields are recorded as null (`api_idempotency_redacted()`). `'idempotency_restore' => '<function>'` reads them back on a replay (`api_idempotency_restored()`: handed the record, returns it), so the retry gets the first answer the header promises; it runs before the handler, so it checks again what the handler checks. Without one, a replay answers them null. A param with `'secret' => true` enters the fingerprint as an HMAC keyed with ENCRYPTION_KEY (`api_idempotency_secret_input()`), not a plain SHA-256 a short password is guessed from offline.
- Why: the row lives a day and a database read needs no key. Used by `POST /design/designs/{id}/prototype-links` (address read back from the link's sealed token, password), `POST /cart-quotes` and `POST /cart-quotes/{id}/link` (`link`, null on a retry) and, since PR #8523, `POST /short-links` (`token_url` of a mode=once link, null on a retry: only `token_hash` is kept, so a lost address is replaced by a new one-time link).
- Webhook secrets stay out of this list: `api_webhooks.secret` is stored readable, since every delivery is signed with it, and the `Webhook` object declares `'secret' => 'string'` (`api_webhook_schema()`); a null on a retry would break that contract while hiding nothing the row does not already hold.

## What stays as it was?
- A dry run takes no key. A route run by the MCP endpoint answers through its hook and records nothing; its reservation is given back at shutdown. Rows are purged after a day (`api_maintenance_purge()`).
