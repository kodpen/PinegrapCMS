---
name: bug-hunt-areas-marketplace-webhook
description: Bug hunt of the marketplace webhook receiver (marketplace_webhook.php, includes/api/outbound/webhook_receiver.php), 2026-12-06, #14001: two faults fixed, one issue, what read clean
---

## What was looked at?
- `marketplace_webhook.php` and `includes/api/outbound/webhook_receiver.php` whole; Trendyol's `mp_trendyol_webhook_packages()` and `mp_trendyol_package()`; the account screen's Register, Remove, Save and Delete actions for the webhook; `mp_import_order()` and `mp_sync_approve_pending()` as the receiver uses them. Tests: `tests/marketplace_webhook_test.php`.

## What was fixed in #14001?
- A webhook still alive at the marketplace after Remove and a new Register presented the old key: a 401 and a firewall offence each time, so five deliveries banned the marketplace's address and the current webhook's deliveries with it. Remove keeps the key among the last five retired ones (`mp_webhook_dropped()`); the gate answers such a key 403, no offence (`commerce/marketplace-webhook-registration.md`).
- No rate limit of its own: in the firewall's monitor mode nothing slowed a flood, which read and decrypted the account on every post. Now 300 a minute per address, 429 before the account is read (`mp_webhook_throttled()`, as the carrier and mail receivers).

## What became an issue?
- #14011: a retried older delivery wrote a package back to an earlier status (Cancelled → Created) in the shared `mp_import_order()`; fixed by skipping a copy older than the row's `remote_timestamp` (`commerce/marketplace-order-older-delivery.md`).

## What read clean?
- Key check: `hash_equals`, an empty stored or presented key never matches, the key is the account's own, x-api-key before Basic, `PHP_AUTH_PW` and the Authorization header.
- The order of refusals (405, 404, 403 before the key, 401 with the offence, 413 before and after the read, 400), the answer's body (no error text), output dropped before the answer.
- Replays of the same delivery: the map row's unique key; a split's cancelled package first and one copy per package (`mp_order_cancellations_first()`); a cancel racing the pull ('already').
- Register and Remove under one lock; Save keeps the webhook's credentials and refuses an owner change; Delete removes the webhook first.

## What was left, and why?
- An account id given again after a delete (MySQL before 8 can reuse the highest id after a restart) would meet a left-behind webhook's key as a wrong key; rare, needs a decision on remembering deleted accounts' keys.
