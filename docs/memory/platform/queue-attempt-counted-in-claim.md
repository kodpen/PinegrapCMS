---
name: queue-attempt-counted-in-claim
description: A queue of the general job that sends to the outside counts the attempt in its claim, before the send, so a row whose outcome cannot be written stops at the limit; how each queue gives such a row up
---

## When does a queue of the general job count an attempt?
- In the claim, before anything is sent: `attempts = attempts + 1` in the `UPDATE` that moves the row's time on, with the count that was read in its `WHERE`. The write after the send records the outcome and does not count again.
- Queues (#21055, PR #21078): webhooks and chat rows (`api_webhook_dispatch()`), staff devices (`pg_push_queue_run()`), visitor notifications (`pg_site_push_claim()`), ActivityPub (`pg_ap_outbox_run()`), ad conversions (`pg_ad_conversion_dispatch()`), the accounting service (`pg_accounting_sync_dispatch()`).
- Symptom: the attempt was counted only in the last write. When that write failed (a full disk, a damaged table) the row fell due again after its claim with 0 attempts, and the same event went out every few minutes without end.

## What does the code after the claim read?
- The row as it was before the claim: the outcome writes `attempts` as read + 1, the claim's own number. The ladders, "failing after 6" and the screens are as they were.
- The device queue's rows have a count each, so its ladder reads the column, already raised.

## What is no attempt?
- A row left out before the claim (its receiver failed earlier in the run, the time is up, quiet hours) is not counted.
- An answer that is no attempt gives the claimed one back: accounting's 429, 401 and "not ready", a visitor push held by a 429.

## What happens to a row whose claims alone used up the limit?
- The next run gives it up unsent. Webhooks and chat: `api_webhook_give_up_spent()`, kept with `next_attempt_at = 0` and the usual line in the activity log. ActivityPub: `failed`. Ads: 3, `ids` NULL. Accounting: `failed`. Visitor push: 3 and `failed_count`, in the tidy-up, once its last push is over a minute old. Devices: deleted, as after the sixth try.
- The reason is the row's last error, else "The outcome of the last attempt was not recorded."
- A webhook subscription is not set to `failing` for it: no answer says the receiver refused, and `api_webhook_deliver()` sets that itself from the sixth failure.

## And a process that is killed during the send?
- The attempt stays counted; the row is due again when its claim runs out (webhooks and devices 120 s, ads 300 s, ActivityPub and accounting 600 s, visitor push the next pass).

## Which queues have the old shape still?
- `marketplace_sync_queue` (`mp_sync_batch_failed()` counts after the call; stock and price are sent again as they are now, a new listing too) and İYS consents (`iys_job.php`, the cursor is saved after the last row). Both run from jobs of their own.

## Where is it tested?
- `tests/queue_attempts_test.php`: every queue's own functions on SQLite (`tests/helpers/queue_attempts.php`), with refused outcome writes, refused claims, overlapping runs and a killed process. A new queue of this kind gets a row in `queues()` there.
