---
name: ebay-order-pull-resume
description: eBay order pull keeps its unfinished window and offset in the credentials (order_pull_resume), resumes it next pass, steps back by orders that left; stale or refused state halves the window
module: ebay
---

## How does a window bigger than one pass get read?
- A pass cut before the last page (the 50-page cap, a fault after a page) keeps `order_pull_resume` in the account's `credentials`: `since` (the cursor), `after`/`before` (the window as sent), `offset` (the page to ask next), `total` (eBay's count then), `saved`. The next pass asks the same window from that offset (`pg_ebay_order_pass()`, pure).
- The last page read: the state is removed and `mp_sync_orders_account()` moves the cursor to the window's end, as before. `mp_sync_orders_account()` did not change.
- Not resumed: `since` is not the cursor ("Try again" moved it; ignored, overwritten), `saved` is 12 hours old or more (`pg_ebay_order_resume_age()`), or `after` is past the 90 days getOrders keeps (`pg_ebay_order_oldest()`).
- A stale state or a refused offset (400 on a page asked at an offset above 0): the state is dropped and the next window reaches half as far past the cursor (a week at first), never under 15 minutes (`pg_ebay_order_span_halved()`); `span` stays in the state until a window completes.

## Why does a resumed pass step back?
- getOrders pages by offset and cannot be sorted by modification. The window's end is past, so no order enters it, but an order modified between passes leaves it and moves every later order one place forward.
- The first page of a resumed pass reads eBay's `total`; when it is lower than the kept one, the pass asks again from the offset less the drop (`pg_ebay_order_resume_offset()`), so no order is skipped. Re-read orders are skipped by the importer.

## Where is the state written?
- By the job only (`mp_ebay_resume_save()` through `mp_account_credentials_store()`, `connectors/base.php`, the store Amazon's pull uses too), as `UPDATE … WHERE id AND credentials = <text the pass read>`: a settings save in between wins and the state is lost, which only restarts the window. Shown on no screen, hint, export or API answer. No schema change.
- Same rule as Amazon's (`amazon-order-pull-resume.md`), decided for #12689 by the architect: state in the credentials under one key, compare-and-write by the job, refused or old state dropped and the window halved.

## What fixed it and what is not verified?
- #12742: a window needing more than 50 pages (10,000 orders) restarted at offset 0 every pass and the cursor never moved.
- Tests `tests/ebay_orders_test.php` (two-pass window, step back, refused offset, settings save winning). Unverified (no live account): that eBay keeps the order of an unsorted answer stable between passes, and that an offset it will not page answers 400.
