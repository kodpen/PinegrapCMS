---
name: dashboard-v2-gallery-order
description: The order of "Add card" in the new dashboard's side panel: cards to add first, those on the dashboard under a label with their count, set again only on opening, a search or a category
---

## In which order do the gallery's cards stand?
- Under the search box and the pills: the cards not on the dashboard, in the list's order (`parts()`, `pg_dash_panel.js`), then those on it under the quiet label "On the dashboard" with their count, each with its button.
- Nothing left to add: one line above the label, "Every card here is on the dashboard."

## When is the order set?
- When the panel opens, on the Add card tile, and when the search or the category changes (`drawList(true)`). A card added or removed meanwhile keeps its place; its button and the count change.
- Why: a card that moved to the other part would jump away under the pointer.
- A card removed from the list keeps the cards' column at its height (`holdHeight()`) until the order is set again or the panel closes: with the page scrolled to its end, a shorter page pulled the panel up by about 100 px at 1440.

Tests: `tests/dashboard_v2_gallery_test.php`.

Related: docs/memory/ui/dashboard-v2-side-panel.md, docs/memory/ui/dashboard-gallery-hunt.md
