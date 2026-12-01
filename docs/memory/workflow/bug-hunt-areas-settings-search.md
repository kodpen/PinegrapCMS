---
name: bug-hunt-areas-settings-search
description: Bug hunt of Site Settings' search box and folded rows (2026-12-01, PR #12729): every hit clicked on a sandbox, the three faults fixed, what read clean, issue #12719
---

## What was the area?
- The search box of the Site Settings dialog (`showHits()`, `score()`, `jump()` in `backend.src.js`; `includes/settings/search.php`; the registry's sections and keywords) and the folded rows (`includes/settings/fold.php`, the fold block of `backend.src.js` and `backend.src.css`). The save of every pane was not read again (`bug-hunt-areas-settings-save.md`), nor the fold modules (`ui/settings-folds-hunt.md`).

## How was it run?
- Sandbox, Turkish panel, Playwright: each of the 160 card rows of `settings_pane.php?search=1` searched by its title and clicked, at 1440 and 390 px; then each field label of the index searched and clicked, measuring where the label stood in the pane. Screens at 1440 and 390 px, light and dark.

## What was fixed?
- Opening a row below a long open row (Ecommerce: Store open, then Payment methods) carried the clicked head about 700 px above the pane. The head now keeps its place.
- A hit found by a field label opened the card at its top: 129 labels sat below the pane (Shipping's last field about 5,000 px down) and a code field stayed in its shut sub-fold. The hit now brings the field into view and marks it (`ui/settings-modal-search.md`).
- A card heading holding a button or a state pill was indexed with their words ("Aramalar Kapalı", "Kanal şablonları Yeni şablon", 15 cards), so "kapalı" found cards by their state.
- Tests: `tests/settings_search_test.php` (`labelAt()` under Node, `pg_settings_card_labels()`).

## What read clean?
- Every card row opens its pane, unfolds its row and comes into view, wide and on a phone; every field label of the index is inside its own card; no keyword list or legacy anchor names a missing section.
- Escape on a focused hit keeps the dialog; the row kept over a save; the hit list at 390 px in the drawer, ellipsis on long places.

## What was left?
- 70 field labels sit behind a switch that is off or a gateway not chosen: the hit stays at the card's top, as nothing there can be shown.
- The index is read once a page; a save does not renew it. No case where that misleads was found.
- Issue #12719: the dashboard's "What is this site for?" opens on top of Site Settings opened from a link (launch journey, outside the area).

Related: docs/memory/workflow/bug-hunt.md, docs/memory/ui/settings-modal-search.md, docs/memory/ui/settings-fold-rows.md
