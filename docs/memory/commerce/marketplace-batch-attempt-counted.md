---
name: marketplace-batch-attempt-counted
description: A marketplace batch counts its attempt in the lease, before the call, and the İYS consent push saves its place after each answered row, so a process that ends during the call does not send without end
---

## When does a marketplace batch count its attempt?
- In the lease (`mp_sync_lease()`), before the marketplace is called: stock and price, falling stock, new listings, listing updates. `mp_sync_batch_failed()` does not count again.
- Symptom (#21137): the attempt was counted after the answer. When the process ended during the call (time or memory limit, a stopped server), the same batch went out again every five minutes and never reached Failed, a new listing too.
- New listings and listing updates go whole (`mp_sync_lease_all()`): when another pass holds one of their rows, nothing is sent and the rows taken are given back.

## What gives the attempt back?
- `mp_sync_lease_back()`: a refusal, a product left out or deleted, a batch with nothing to send. The connector's `deferred` products (rate limit, time budget) in their own update.
- A refusal must give it back: `mp_sync_revive()` sends again the failed stock rows whose attempts are used up, and a refusal on the last try would look like one.
- "Ask later" (`retry` with or without `retry_after`) costs one attempt, as it always did.

## What happens at the limit?
- `mp_sync_close_spent()`, at the start of a push, closes the due rows whose leases alone used up `mp_max_attempts()` (6): failed, unsent, with their last error, else "The job ended before the answer of the marketplace was recorded.", and one log line an account and kind. They stand among the failed ones on the account's screen, where Try again clears the count.
- A stock and price row is still revived once an hour, by the older rule of `mp_sync_revive()`.

## How does the İYS push go on after a cut?
- `pg_iys_push()` saves `push_id` after each answered row, not after the last. The row it was cut in goes again; none is passed over.
- A refusal told for two numbers is one row: cut between them, both go again, which İYS takes as the same answer.

## Tests?
- `tests/marketplace_batch_attempts_test.php`, `tests/iys_push_cut_test.php`.
