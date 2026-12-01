---
name: visitor-push-read-limit
description: Visitor notifications' read limit at the door site_push.php (#12740): a valid secret counted per subscription, an unknown one per address, 120 an hour each, no schema
module: site_push
---

## How are the site worker's message reads limited?
- `action=message` is counted by `pg_site_push_throttled('read', $secret)` before the message is read, in one of two `waf_rate` buckets, `PG_SITE_PUSH_READ_LIMIT` (120) per `PG_SITE_PUSH_READ_WINDOW` (an hour) each.
- A secret naming a subscription counts in that subscription's bucket (subject `site_push:<id>`, scope `PG_SITE_PUSH_READ_KEY_SCOPE` = `site_push_key`), never the address's. An unknown or malformed secret counts in the address's bucket (scope `site_push_read`).
- The choice of bucket is pure `pg_site_push_read_over()`; tests in `tests/site_push_read_limit_test.php`.
- Writes (subscribe, stop, order, renew) stay 10 an hour per address (`site_push_write`).

## Why per subscription?
- Symptom (#12740): one news push wakes every subscribed browser within seconds; behind one shared public address (an office, a school, a carrier) the 121st reader and all after got 429 and the fixed "Open the site to see what is new." instead of the news.
- Architect (2026-12-01, #12740): only reads without a valid secret count against the address, which is what stops a script guessing secrets; a valid secret is held by its own 120 an hour, so a leaked or looping key cannot hammer the door. No setting, no schema change, the constant kept.
- The subscription bucket fits `waf_rate.bucket_key` VARCHAR(64): a 40-character hash, `|` and the scope.

## What does a refused read leave behind?
- The 429 is answered before `pg_site_push_waiting_message()` runs, so the queue row stays pushed (status 1), not read; the panel's sent list counts pushes, not reads. The worker shows its fixed notice for a 429 as for any failed read.
- One lookup by `secret_hash` (unique) now runs before the count, also for a refused guess.
