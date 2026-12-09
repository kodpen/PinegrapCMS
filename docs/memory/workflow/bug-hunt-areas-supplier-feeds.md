---
name: bug-hunt-areas-supplier-feeds
description: The bug hunt in Products › Supplier feeds (2026-12-09, #14716): the screens, the price rule card, the test pull, the sync and the API; four faults fixed, what read clean, what is left
---

## Which area was it?
- Products › Supplier feeds (`commerce/supplier-feed.md`): `edit_supplier_feed.php`, `view_supplier_feeds.php`, `includes/fn/supplier_feed*.php`, `includes/api/resources/supplier_feeds.php`. Earlier hunts: `bug-hunt-areas-supplier-feed.md` (the pull, readers, amounts), `bug-hunt-areas-supplier-feed-drafts.md`.

## What was fixed? (#14716)
- Edit supplier feed, "Rules by category or brand": a row with a fixed amount of 0 and no margin (it drops the feed's fixed amount for that category or brand) was saved, then drawn with an empty fixed box, so every later Save was refused with "Enter a margin or a fixed amount". The row's 0 is drawn now.
- A refused Save drew the price rule from what passed the checks: a wrong margin went blank and a row with an error vanished. The card is drawn as typed (`shown` of `pg_supplier_feed_rules_input()`).
- With Accounting off the "Supplier account" box is not drawn, so every Save wrote 0 and the feed lost its ERP account (the stock plan's supplier). A form without the box keeps it; a saved account made passive since stays offered with "(Passive)" instead of falling to None.
- Test pull matched differently from the pull: a product in the Recycle Bin by its code, and a code two products hold (the pull fails it, "Two products have this code"), showed as Would be changed or closed; a record whose barcode belongs to a binned product showed as Would be added. It now matches with `pg_supplier_feed_match_pick()` on live products and skips both.
- Tests: `tests/supplier_feed_screen_test.php`.

## What was read and found clean?
- Rights and tokens on both screens; Pull now, Test pull and Delete posting the id from the list; Accept, Reject and Accept all scoped to the feed.
- Price rule: percent and amount reading, the rule pick (category and brand, case-blind), ,90 and ,99 rounding with the floor, held prices (under half, over ten times).
- Sync: phases, cursors, the lock, the drop brake's counts, the writers, closing and reopening; reprice after Update Exchange Rates.
- API: the three routes, scopes, 409 answers, the run list's cursor and limit (1 to 250 by the schema); only the host is returned.

## What is left?
- The test pull matches every record again; the pull keeps an item's product once matched. A product renamed since shows as Added plus Closed in the test, not in the pull.
- The list's Last pull pill says OK for a feed switched off by "Read the feed again" until its fields are saved; Pull now is hidden then.
- Pull now on a paused feed switches it on before the lock (left by the first hunt).
