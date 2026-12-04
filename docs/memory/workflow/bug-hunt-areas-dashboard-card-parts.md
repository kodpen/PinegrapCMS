---
name: bug-hunt-areas-dashboard-card-parts
description: Bug hunt of the dashboard card parts (2026-12-04, #13151, DP1-DP5): two faults and a Turkish text fixed, what was opened on a sandbox and read clean, what was left
---

## Which area was it?
- The parts built by DP1-DP5 (#12543, #12559, #12644, #12653, #12673): the registry and request path (`cards.php`, `run.php`, `layout.php`, `page_grid.php`), `pg_dash.js` and the "Parts" group in `pg_dash_edit.js`, Users on Online Engagement, Stock on Ecommerce Summary, Needs optimizing on File Management, Top pages on Google Analytics, Overloaded on Team Pulse, the Firewall card's "Turn on the firewall" link.
- Not read: Next up (`queue.php`), the Sales map card.

## What was fixed?
- Stock part: the first tile read "Products with stock 4" beside "Out of Stock 2". It counts every product whose stock is tracked, those at zero too (as old widget 3's "N products"); the label is now "Products tracked" ("Stok takipli ürün").
- Users part: its `every` (60) was measured from the answer, so on the default 60-second refresh the part was always "read less than a minute ago" and was read every two minutes. Now stamped when the request is sent, with a second of grace (`pgDash.partFresh()`, Node test in `dashboard_v2_parts_test.php`).
- Turkish "Optimize this image": "Bu görseli optimize et" (was "Bu Görseli", a capital in mid-phrase); the File Manager and the design files share the key.

## What was opened on the sandbox?
- `welcome.php` at 1440 and 390 px as admin, with a stored layout from before the parts (no `parts` key): Stock and Users drawn by their defaults, Needs optimizing and Overloaded off.
- Each part switched off and on from Card settings (popover, and the phone sheet at 390 px): the card is drawn again at once, the layout stores only the switched keys, a reload keeps them. Stock off leaves the card's chart and "See all"; Users off leaves Last visits.
- "Optimize this image" from the part: back on the dashboard with the "optimized (572 KB → 73 KB)" notice, the image gone from the list.
- `ayse.yilmaz` (role 3) with the e-commerce reports right only: Ecommerce Summary with Stock, the "Out of Stock" tile without a link; File Management, Online Engagement, Team Pulse not offered.
- No console error, PHP notice or horizontal scroll in any state.

## What read clean?
- A card with every part off reads no part rows and the answer has no part key; `data.empty` is cleared only while a part's data is there; File Management reads Needs optimizing only on a card that holds files; Team Pulse and Google Analytics send their empty line before any part.
- Gates: the stock link follows the `shop` gate, the firewall link `pg_settings_may_open('firewall')`; the Users part lists the reader's role and below, the reader left out.
- Turkish texts of every part and the "Card parts" kicker ("Parçalar").

## What was left?
- Needs optimizing's "N more" opens all Pictures (`view_folders.php?view=images`), not the File Manager's "Not optimised" filter: the File Manager takes no filter from the address, a change to that screen outside this area. The list sorts by size, so the largest images are on top.
- On Online Engagement the card's "See all" stands before the Users part: it opens the visitor report of the pages above it, and the drawing puts the part last (`ui/dashboard-card-parts-drawing.md`).
- Overloaded and Top pages were read in code and their unit tests, not on screen: the sandbox has no Workspace board load over 100% and no Google Analytics link.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/ui/dashboard-v2-card-parts.md, docs/memory/ui/dashboard-v2-shop-stock-part.md
