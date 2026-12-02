---
name: amazon-order-pull-resume
description: Amazon order pull keeps its unfinished window and page token in the account's credentials (order_pull_resume) and resumes it on the next pass; stale or refused state halves the window
module: amazon
---

## How does a window bigger than one pass get read?
- A pass cut before the last page (429, the 20-page cap, another fault) keeps `order_pull_resume` in the account's `credentials`: `since` (the cursor), `after`/`before` (the window as sent), `next_token`, `saved`. The next pass asks the same window from that token (`pg_amazon_order_pass()`, pure).
- The last page read: the state is removed and `mp_sync_orders_account()` moves the cursor to the window's end, as before.
- Not resumed: `since` is not the cursor ("Try again" moved it; ignored, overwritten), or `saved` is 12 hours old or more (`pg_amazon_order_resume_age()`).
- A stale state or a refused token (400 on a page asked by token): the state is dropped and the next window reaches half as far past the cursor, never under 15 minutes (`pg_amazon_order_span_halved()`); `span` stays in the state until a window completes.
- Written by the job only (`mp_amazon_resume_save()` through `mp_account_credentials_store()` in `connectors/base.php`, shared with eBay's pull), as `UPDATE … WHERE id AND credentials = <text the pass read>`: a settings save in between wins and the state is lost, which only restarts the window. Shown on no screen, hint, export or API answer.
- Architect (2026-12-01): resume by the page token in `credentials`, no schema change; halving alone cannot finish a quarter hour needing more than a pass.

## What fixed it and what is not verified?
- #12689: a window needing more pages than a pass reads restarted at page 1 every pass and the cursor never moved.
- Tests `tests/amazon_orders_test.php` (two-pass window, page cap, refused token, settings save winning); fixture `pagination-token-invalid.json`. Unverified: how long a token lives (12 hours assumed), that a refused token answers 400.
