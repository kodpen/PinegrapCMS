---
name: webhook-delivery-hunt
description: Bug hunt of outbound webhook delivery: expired application keys and scopes taken away after queueing are now refused at send time; what read clean (claim, retries, signature, SSRF guard, log address)
---

## What did the hunt fix?
- An application past `api_apps.expires_at` is refused by the API (`api_authenticate()`, 403 `application_expired`) but kept being queued for and sent events: enqueue and delivery read only `status`. Now both ask `api_webhook_app_usable($app, $now)` (same test as the API: a key expiring this second still works, a key whose owner is disabled or deleted does not, `application-access-row-state.md`); at delivery the row is dropped like a disabled application's.
- A row queued while the application held the event's scope was sent whatever it held at send time: a retry ladder runs for hours and held rows wait a week for Send again. `api_webhook_deliver()` now asks `api_webhook_scope_lost()`; a lost scope drops the row and writes the same bell line as the enqueue skip (`api_webhook_scope_skip_note()`, `api-webhook-event-scopes.md`).
- Test: `tests/webhook_delivery_test.php`.

## What read clean?
- Claim: the dispatcher's conditional `UPDATE … next_attempt_at = now + 120` with `mysqli_affected_rows() === 1`, which counts the attempt too; two overlapping runs do not send one row twice.
- Retries: only network failure, 408, 429 and 5xx retry (`api_http_should_retry()`); the ladder of `api-webhook-events.md`, then `next_attempt_at = 0`; given-up and held rows are swept after a week. A row whose outcome could not be written did retry forever until #21078 (`platform/queue-attempt-counted-in-claim.md`).
- Signature: computed at send time over the exact bytes sent (`api_webhook_delivery_headers()`): the queued ones, unless a field went empty at sending (`event-fields-second-permission.md`); the site never verifies its own signatures, so there is no compare to time.
- Address guard (`includes/api/outbound/http.php`): resolved once, checked against private, loopback, link-local and reserved ranges, curl pinned to that address with `CURLOPT_RESOLVE`, no redirects. PHP's `parse_url()` and curl agreed on the host for the userinfo, backslash, fragment and query tricks tried; bracketed IPv6 literals are refused.
- A failed query is fatal through `pg_db_run()` (`output_error()`), so it is never read as an empty queue or a missing subscription.
- Log and errors: the given-up line and Site Log lines mask the address (`api-webhook-log-address.md`); `last_error` holds curl's message or `HTTP <code>`, never headers or the secret.
- Deleted subscription or application: its queue rows are deleted with it (`api_webhooks_delete()`, panel removal, `api_webhooks_delete_for_app()`, the maintenance sweep); stray rows are dropped at delivery.

## What was left?
- Retry (`POST /webhooks/{id}/retry`, panel "Send again") pressed while a row is in flight resets it to due; a second run may send that row again. Rare (needs overlapping runs), not changed.
