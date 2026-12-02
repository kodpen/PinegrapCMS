---
name: phone-width-fixes-steps
description: Steps PW1 to PW3 of phone-width-fixes: the list table below 768 px (page scroll, sticky bar, rows on scroll, empty cells), the save bar's disabled button, the counter sale on a phone
---

## PW1: how does a list scroll on a phone?
- `assets/css/backend.src.css` (`.pg-list-table`, `.pg-list-table-scroll`, the phone block at `td::before { content: attr(data-pg-label) }`), `assets/js/pg_list_table.js`.
- Below 768 px the frame has no `max-height` and the rows do not scroll in it: the page scrolls. Sideways clipping stays (the comment at `.pg-list-table-scroll` says why).
- The frame's bar (Select all, quick edit, columns, Details) sticks under the top bar while its list is on screen.
- Rows on scroll: `watch()` gives its `IntersectionObserver` the scroll box as root today; below 768 px the root is the window, and the observer is made again when the width crosses 768. `fit()` still sets `--pg-list-table-top` for the wide layout.
- The selection bar, the details panel and the search work as today; check each at 375 px.
- A cell with no value is left out of the card: `data-pg-empty` on the cell, set as rows are drawn and after a quick edit, where CSS `:empty` does not reach (white space, an empty wrapper). Never on a quick-edit field, the name or the row's buttons.
- Node tests for the mark and for which root the observer gets. Opened on a sandbox: Products, Forms and Shipping methods at 375 px (a long list scrolled to its second load), a quick-edit view, and 1440 px unchanged.

## PW2: what does a disabled button on the save bar look like?
- `assets/css/backend.src.css`, beside `nav.buttons.navigation .btn-solid.theme-secondary`.
- A disabled `.btn` on a floating bar (`.position-sticky`, `.pg-savebar`) has no opacity: the look's disabled fill and text colours, so nothing behind shows through. Light and dark.
- Opened on a sandbox: Offers' create screen with "Create · 1 missing" and one edit screen, wide and 375 px.

## PW3: what changes on the counter sale?
- `add_order.php`, `assets/js/add_order.js`, after CS1 of `shop-desk-first-use.md` has landed.
- Key hints (F2, F4, F9) are not drawn where the device has no keyboard (`@media (hover: none)`); the keys still work.
- One "Complete the sale" at a time: the page's own is not drawn while the floating bar shows.
- The product box's placeholder fits 375 px.
- Opened on a sandbox at 375 px and wide.

## What does every step keep?
- New texts through `lang()` and `php tools/tr_add.php`; the PR's "Screen check" filled; what the step meets on its screen it fixes.
