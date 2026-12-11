---
name: tour-keys
description: Which keys the guided tour engine (pg_tour.js onKey) takes: Escape from anywhere, Enter and the arrows only from its bubble or with nothing focused; a page field or button keeps its keys (#15119)
---

## Which keys does the tour take?
- `assets/js/pg_tour.js` `onKey` listens on window in the capture phase. Escape ends the tour from anywhere.
- Enter, ArrowRight (next) and ArrowLeft (back) count only when `keyIsForTour(event.target, bubble)` holds: the key was pressed inside the bubble, or nothing holds focus (body, html, document). A key pressed in a page field or on a page button is left to the page: typing, the caret arrows and Enter (a form's Return save, a button's click) work as without the tour.
- Inside the bubble, Enter on a focused Skip or Back button is that button's own click (PR #3190); only Next and the step text read Enter as Next.
- Tab wraps inside the bubble only while focus is in it.

## Why?
- Issue #15119 (Product, Product group, found by the panel ease rounds): `onKey` read Enter and the arrows wherever they were pressed. The veil holds clicks, but a screen's script or a step's `before()` can put focus in a page field; a person typing there and pressing Enter moved the tour to the next step instead of saving, and the page got nothing until the tour was closed.
- Architect (2026-12-12): a bug, fixed in the shared engine, so the frame tour, the File and Catalog Manager tours and the Workspace tour all leave page keys alone. The steps, texts and when a tour starts did not change.
- The designer's own first tour already took its arrows only inside its bubble (`designer/designer-first-tour-keys.md`).

## What checks it?
- `tests/tour_engine_test.php` `test_tour_engine_leaves_keys_in_the_page_to_the_page` runs `keyIsForTour()` in Node and checks Escape is read before the guard and the guard before Enter. `tests/return_key_buttons_test.php` pins the Skip/Back guard.
- Sandbox: Add/Edit Product and Add/Edit Product group at 1440 and 390 px; with the tour at step 1 the Name field took typing, arrows and Enter (the group saved), a page button took Enter, and Enter or ArrowRight on Next still moved the tour.

Related: docs/memory/ui/guided-tour.md, docs/memory/ui/return-key-default-button.md, docs/memory/ui/tour-auto-start-first-click.md
