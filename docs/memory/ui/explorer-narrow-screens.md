---
name: explorer-narrow-screens
description: File Manager and Catalogue Manager below 1024 px: the details sheet, no keyboard hint on touch, breadcrumb folding under "...", the toolbar's two phone rows, the Files view's one-row bar from 768 px
---

## How are an item's details read on a tablet or phone?
- Below 1024 px the preview panel (`#explorer_preview_pane`) has no room and stays hidden. "Details" in the item menu (only offered at that width, `detailsSheetWidth()`) and the "Details" row of Quick look's ⋯ menu (drawn at that width only, `view-windows-head.md`) call `openDetailsSheet(item)`: it selects the item (so `renderPreview()` fills the panel) and adds `details-sheet-open` to `#explorer_app`, which draws the same panel fixed on the right (max 420 px) over a backdrop.
- It closes with `#explorer_details_close`, the backdrop or Escape (a capture-phase listener, so the screen's own Escape handling does not also clear the selection). Focus goes back where it was.

- "Where is it used?" of the item menu opens the same sheet below that width, since its answer is drawn in the panel; before #19225 the hidden panel took it and nothing was seen.

## Why does Quick look show no keyboard hint on a phone?
- `@media (hover: none) and (pointer: coarse)` hides `.ql-hint` ("Space closes, the arrow keys walk the folder"): a touch screen has neither key.

## What happens when the crumbs do not fit?
- `renderBreadcrumb()` draws, then `fitBreadcrumb()` folds the leading crumbs one by one under a "..." menu until the rest fits; the last crumb always stays. A deep path's own "..." menu takes them too (crumbs left of it go first), so there is never two.
- Folded crumbs stay in the markup (`crumb-folded d-none`); a menu entry clicks the hidden crumb, so every mode keeps its own action (folder id, catalog group, backup path, ERP folder).
- The open folder's name gives way last: `fitBreadcrumb()` folds with `crumb-measure` on the list (the name at full width), then the name is cut at its end with an ellipsis, its whole text in the tooltip. Before #14320 the bar was scrolled to its end, so a phone showed "m Sayfalar ve Dosyalar" with "..." out of sight; `showBreadcrumbEnd()` now rarely has anything to scroll.
- Before (#5225) the bar was only scrolled to its end, so its fade showed a crumb cut mid-word ("erim / Tüm Sayfalar ve Dosyalar").

## What is the toolbar on a phone?
- Below 768 px `#explorer_toolbar` is the shared two rows (`.pg-toolbar-rows`, `screen-toolbar-phone-rows.md`): the head holds New, the search box and ⋯; the tools row holds Import / Export, Up, the location, Filters, the scope menu (Files view), the view switch and the Recycle Bin, on one line that scrolls sideways. Every view of both screens (`view_product_groups.php` includes `view_folders.php`) is 90 px at 320 and 360 px; it was three to four rows, 164 px (#13287).
- The location (`#explorer_breadcrumb`) is the tools row's one flexible part, never under 8rem; it folds under "..." to fit. It is `position: static` there, so the "..." menu hangs off the bar and is not cut off by the scrolling row; the long-crumb fade is a mask there.
- `clampToolbarMenu()` measures a menu's left from `menu.offsetParent` (the bar on a phone, the wrapper wider).
- From 768 px up each part takes its old place by `pg-toolbar-at-N` (New 1, Import / Export and Up 2, location 3, search 4, Filters and scope 5, view and bin 6, ⋯ 7): the wide bar is pixel-identical. Pinned by `tests/explorer_toolbar_rows_test.php`.

## How does the Files view keep its toolbar on one row from 768 px?
- With the scope menu shown (`#file_scope_wrap` not `d-none`), the search box shrinks (`flex: 0 1 200px; min-width: 7rem`), the breadcrumb's minimum drops to 7rem and the scope label is cut with an ellipsis at 9rem, instead of the view switches, the bin and ⋯ wrapping to a second row. Only from 768 px up: on a phone the search has the head row's room.

Fixed #5223, #5225, #13287.
