---
name: bug-hunt-areas-supplier-feed-drafts
description: The bug hunt in supplier feed drafts (2026-12-06, #13875): match again before drafting, a set made in part, a failed draft after a cut, a trailing separator; what is left
---

## Which area was it?
- Supplier feed drafts (`commerce/supplier-feed-drafts.md`): `includes/fn/supplier_feed_drafts.php` and its test `tests/supplier_feed_drafts_test.php`. Earlier hunt of the feeds: `bug-hunt-areas-supplier-feed.md`.

## What was fixed? (#13875)
- Two feeds new on the same day carrying one product (same code or barcode): both applies saw no product, both drafts phases made one, so the shop had two products of one code. The records are now matched again right before drafting (`pg_supplier_feed_draft_found()`).
- A variant set made in part (a variant's row not written) was counted wholly failed with its group and variants left behind, so every pull made another set. The made variants are now kept (`pg_supplier_feed_draft_set_ids()`).
- A failed draft was tried, and counted failed, again each time its spool file was worked again after the deadline cut it; enough slow failures before the cut kept the phase from moving on. `state.left` now skips them in that pull (`pg_supplier_feed_draft_todo()`).
- A category written with a separator at its end ("Ev > Mutfak >") found no group by its last step; it now takes the last named step.

## What was read and found clean?
- Spool: one model's records in one file whatever the case; a line not UTF-8 safe loses the value, not the line; a record read twice counts once; a dismissed record or a record already drafted makes none.
- Draft price: the rule of the record's category or brand, net of the record's VAT when prices include it, 0 without a rule, rate or buy price; first price history row `supplier`. The item gets product, active 1, stock and buy price.
- Pictures: `check_address`, the upload cap, picture answers only, one address fetched once per model, the file owned by the feed's maker; the temp file is per feed, under the feed's lock.
- Set name: the shared leading words, case-blind, trailing separator cut; group: browse groups only, binned ones skipped.

## What is left?
- Pictures stored for a draft whose product then fails stay in the file library unused (no product refers to them); the next pull fetches them again.
- A model with one product drafted on its own and a second record later: two single products, never a set (the decided rule makes a set only of two new records or an existing set).
- A category written with HTML entities (`Ev &gt; Mutfak`, some CSV feeds) is not split.
- A record without a buy price still becomes a draft at price 0 beside its "No buy price" line (the documented behaviour).
