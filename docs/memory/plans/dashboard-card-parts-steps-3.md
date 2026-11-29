---
name: dashboard-card-parts-steps-3
description: Plan dashboard-card-parts, DP2 to DP5: the parts Stock (Ecommerce Summary), Needs optimizing (File Management), Top pages (Google Analytics), Overloaded (Team Pulse), the Firewall link, close-out
---

## Where is the plan?
- `dashboard-card-parts.md`; board P2 of the drawing and its table. The mechanism every part uses: `dashboard-card-parts-steps.md` (DP1).

## DP2: the Stock part of Ecommerce Summary (board P2)
- `shop` gains `stock` ("Stock", on at first, read with the card).
- The old widget's one query (`widgets/widget_3.php` 74) moves into `pg_dashboard_stock_summary()` beside `pg_dashboard_ops_stock_counts()` (`widgets/widget_9.php` 513); widget 3 calls it, so both dashboards show the same figures.
- The answer's `stock`: products tracked with the pieces under it, the stock value (`products.price` times the quantity, integer minor units, `pg_dashboard_v2_money()`), products out of stock. Now, whatever the card's period.
- `pgDash.renderers.shop` (`pg_dash_cards_shop.js` 90), after the best sellers: the kicker "Stock" and three tiles in a row; at width S they stand as three rows, label left and figure right.
- The out of stock tile is a link to `view_products.php?filter=out_of_stock_products` for a reader the Operations Desk card gives that link (`cards/ops.php` 233), in the rose tone above zero and quiet at zero.
- Tests: the part's answer from a fixed summary (pure), zero, a value that needs rounding. Memory: `ui/dashboard-v2-shop-cards.md`.

## DP3: Needs optimizing and Top pages (both off at first)
- `files` gains `optimize` ("Needs optimizing"): the old widget's list (`widgets/widget_18.php` 95 to 160), its condition and its role rule (lines 30 to 46) moved into a function both call. At most 5 rows, largest first: name, size, and the old one-click "Optimize this image" link (`optimize.php?id=…&send_to=welcome` with the token) only where the old widget drew it; under them "N more" to the file list.
- Nothing to optimize: one line "Every image is optimized." in the look's good tone.
- `ga` gains `pages` ("Top pages"): the first 5 of `$report['pages']` of the stored hourly report (`widgets/widget_32.php` 158), name and views, as ruled rows under the sources bar. No request to Google is added.
- Tests: the rows from fixed rows for each part, the empty states. Memory: `ui/dashboard-v2-content-cards.md` and the Google Analytics card's file.

## DP4: Overloaded, and the Firewall card's link
- `team` gains `overloaded` ("Overloaded", off at first): people with more planned today than the day holds, the old widget's rule (`widgets/widget_30.php` 82: planned minutes over capacity, above 100%) moved into a function both call. A row: the person, "N tasks planned today", the load ("135%") at the end, opening `workspace_board.php`. At most 5, heaviest first. Nobody over: nothing is drawn, no heading.
- Not a part: while `waf_mode()` is off the Firewall card's line "The firewall is off: only sign-in lockouts are recorded." is followed by the link "Turn on the firewall" (`pg_settings_link('firewall', 'pgset-waf')`, as `widgets/widget_21.php` 268), for a reader who may open that setting.
- Tests: the overload rows from a fixed board, the link's presence by mode and role. Memory: `ui/dashboard-v2-security-team-cards.md`.

## Every step: what else?
- New texts through `php tools/tr_add.php`; an old widget's text is reused with its exact English.
- Screen check on a sandbox, 1,440 and 390 px, light and dark: the part on and off, each state of its card, the widths S, M and L.

## DP5: close-out
- `ui/dashboard-v2-edit-mode.md` holds the parts mechanism; each card's file its part; `ui/dashboard-old-new-parts.md` is rewritten to what is still missing, or deleted when nothing is.
- `ui/dashboard-card-parts-drawing.md` stays with its sheet. This plan's four files are deleted.

Related: docs/memory/plans/dashboard-card-parts.md, docs/memory/plans/dashboard-card-parts-steps.md, docs/memory/ui/dashboard-v2-shop-cards.md
