---
name: shop-screens-keyboard-hunt
description: Bug hunt of the shop's panel screens by keyboard alone (2026-12-22, #17890): orders, returns, products, offers, gift cards, contacts; what was fixed, what is clean, what was left
---

## How was it walked?
- A sandbox filled by `tools/showcase/seed.php`, Playwright sending only Tab, Shift+Tab, Enter, Space, Escape and the arrows, at 1440 and 390 px, light. At every stop: is the focus ring drawn, is the control on screen, does something lie over it.

## What was fixed?
- The sticky save bar covered the focused field: 98 px of bar against 64 px of scroll padding, 209 px against 112 px on Edit Product on a phone. The bar is measured now (`ui/edit-screen-wide-layout.md`).
- A list's name column, buttons column and heading covered the focused heading or cell; on a phone the selection bar covered it on Shift+Tab. `uncover()` / `coverShift()` in `assets/js/pg_list_table.js` scroll it clear. Scroll padding does not do: the buttons in the sticky column would push the table at every Tab.
- Invisible sort headings in the phone's Tab order (`ui/list-table-driver-sort.md`).
- A filter list reloaded the screen on the first arrow step (`ui/select-commit-on-pick.md`).
- A dialog opened from a row's menu dropped the focus as it closed (`ui/dialog-focus-on-open.md`).
- Edit Product: moving an attribute, closing Add Option and choosing the first picture dropped the focus (`ui/focus-after-removal.md`).

## What is clean?
- Orders list: Month, Sort by, Columns, Export and row menus, row ticking with the arrows and Space, bulk action confirms, Details. View Order: Refund, Cancel Order, Restore Order and Delete windows, ⋯ menu, shipped quantity, dates, tracking numbers (Enter adds one, sends nothing), Print.
- Returns: list, Approve Selected, Approve the Return, Mark the Goods Received, Record a Return. Products: Quick edit, View images, Modify Selected, New Attribute, picker, product group list, Save. Offers: ready offers, Add condition, Add result, Options, enable and disable. Gift cards: create, Quick edit. Contacts: Organize, both Merge windows, Edit Contact folds, menu and picture.
- Tab passes the browser's own bar once at the end of a modal dialog: that is the browser, not a lost focus.

## What was left?
- Not walked: Create Label and the pickup window (no carrier account on a sandbox), a merge that joins contacts, a refund sent to a provider.
- After a full page save the focus starts at the page's top, as on every panel screen.

Related: docs/memory/ui/list-quick-edit-keyboard.md, docs/memory/ui/panel-focus-ring.md
