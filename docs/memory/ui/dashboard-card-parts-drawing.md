---
name: dashboard-card-parts-drawing
description: The drawing of the new dashboard's card parts (2026-11-29): boards P1 to P3: Users on Online Engagement, Stock on Ecommerce Summary, the "Parts" group of a card's settings; where the sheet is
---

## Where is it?
- `docs/memory/ui/dashboard-card-parts-drawing/parts.html` (removed once built; in git at `592ad1f18a`) with `parts-dark.jpg` and `parts-light.jpg`. Its labels are Turkish as the owner reads them; this file names them in English as the code does.
- It is the composition the card parts were built from (`ui/dashboard-v2-card-parts.md`). The look is the dashboard's own (`ui/dashboard-v2-drawn-look.md`): a step builds each part from the dashboard's existing classes, not from the sheet's.
- Not posted in the agent channel: it carries no decision of the owner's (`workflow/architect-draws-new-part.md`). The dashed frame on a board marks what is new.

## Board P1: the Users part of Online Engagement
- Two cards: somebody on the site (the figure, the minute bars, "Pages they came to") and nobody ("Nobody is on the site right now.", "Last visits"). In both the part is the card's last block.
- A kicker "Users" with the count at its end ("3 online"), then at most six rows: the face with a presence dot (green online, amber away, grey offline), the name, under it "Online", "Away · 6 minutes ago" or the last seen ("2 hours ago", "Yesterday 17:40", "3 days ago"), and the "Start Chat" button at the row's end.
- The last row of the second card has no button: the reader may not talk with that user.
- Beside the cards, the rule in words: the order, six at most, who is listed (the old widget's rule, site members too, the reader left out), the time, the button, the read once a minute.

## Board P2: the Stock part of Ecommerce Summary
- The card as today (two tiles, the week's bars, "Best sellers"), then a kicker "Stock" and three tiles: products tracked with the pieces under it, the stock value, and "Out of stock" in the rose tone with an arrow, a link to the product list filtered to out of stock.
- Under the card: the stock figures are now, whatever the period.

## Board P3: the "Parts" group of a card's settings
- Two settings boxes as the edit mode draws them (`ui/dashboard-v2-edit-mode.md`): Online Engagement (no period) with the kicker "Parts" and the check "Users", then the "New" badge check and Done; Ecommerce Summary with Period, Compare, "Parts" and the check "Stock", the badge check and Done.
- Only the "Parts" group is new. A card with no part has no group; a part that starts off is an empty check.

## The table on the sheet
- What the old dashboard shows that a new card does not, and how it comes back: Users and Stock on from the start, Needs optimizing, Top pages and Overloaded off, the Firewall link a fix. The same in words: `ui/dashboard-old-new-parts.md`.

Related: docs/memory/ui/dashboard-v2-card-parts.md, docs/memory/ui/dashboard-old-new-parts.md, docs/memory/ui/dashboard-v2-drawn-look.md
