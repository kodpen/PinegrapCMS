---
name: dashboard-old-new-parts
description: What the old dashboard's widgets show that the new dashboard's cards do not (compared 2026-11-29): the missing parts by card, where out-of-stock products are, what is left out on purpose
---

## How was it compared?
- Architect (2026-11-29), on the owner's message 15991 ("eski panodaki bazı özellikler yeni panoya geçmemiş mesela stokta tükenen ürünler gibi"): every text of each old widget (`includes/dashboard/widgets/widget_<n>.php`) was looked for in the new dashboard's files (`includes/dashboard/v2/`, `assets/js/pg_dash*.js`), then each miss read in both.
- Every old widget has a card. Nothing was left out by a recorded decision but the Subscriptions figures (`workflow/decisions-made-product-21.md`). What is missing are parts inside cards, and the tools of System Status, which that day's comparison did not name (since brought, below).

## Where are out-of-stock products on the new dashboard?
- The Operations Desk card (`ops`): the lane "Out of stock" with up to 3 products, "N more out of stock" and "N running low" (`cards/ops.php`).
- The Next up card (`queue`): the row "N products out of stock" with "Add stock".
- Both are in the Ecommerce preset. The Ecommerce Summary card (`shop`) lacks the old widget 3's stock line: stock value, products, pieces, "N out of stock".

## Which parts are missing, and what brings them?
- Online Engagement (`engagement`, old widget 4): the list of users (online, away, offline with last seen) and the count of online users. Plan `dashboard-card-parts`, DP1.
- Ecommerce Summary (`shop`, old widget 3): the stock line. DP2. Its "Average order", "Last order" and "All Time" figures are not brought: the card's period and the sales report hold them.
- File Management (`files`, old widget 18): "Needs optimizing" with the one-click "Optimize this image". DP3. "Largest files" is not brought: the file list sorts by size.
- Google Analytics (`ga`, old widget 32): "Top pages". DP3. "Top sources" is the card's "Traffic sources" bar; "Key events" is not brought.
- Team Pulse (`team`, old widget 30): "Overloaded". DP4.
- Firewall (`firewall`, old widget 21): the "Turn on the firewall" link while it is off. DP4.
- System Status (old widget 2): the "Maintenance and tools" column (table scan, cache clear, CA bundle update, Storage, Clean Up, the Fix buttons). Found by the owner on 2026-11-30; brought as Site Settings' Tools row, the card's "Tools" link and the Fix in its chips (#12604, #12637, `ui/settings-maintenance-tools.md`), not as a part: the card stands outside the grid.

## What is left as it is?
- Online Engagement's "Waiting for a reply" chats: the chat's own count shows them; where the chat opens from is the chat plan's (poll 274, `ui/chat-entry-drawing.md`).
- Visitor Summaries' "Last 12 Months": a card's period is one of three; the visitor report holds the long view.
- Operations Desk's rows of products running low: the card counts them and links to the list.
- Activity, Offers, My Tasks, Waiting on Me, My Week, Performance, Sales Map, Exchange Rates, Calendars, Comment Moderation, Orders: drawn anew with nothing lost.

## What does a later comparison do?
- It reads the greeting and the System Status card too: they are drawn outside the grid (`includes/dashboard/v2/page_greeting.php`, `page_status.php`).
- A part found missing is added as a part of its card (`plans/dashboard-card-parts.md` while it runs, `ui/dashboard-v2-edit-mode.md` after), not as a new card and not on the card's face without a switch.

Related: docs/memory/plans/dashboard-card-parts.md, docs/memory/ui/dashboard-v2-overview.md, docs/memory/ui/dashboard-v2-shop-cards.md
