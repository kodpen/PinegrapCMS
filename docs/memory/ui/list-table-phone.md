---
name: list-table-phone
description: A list on the table driver below 768 px: the phone card (name, first four shown columns, buttons, "Details"), the page scrolls instead of the frame, the sticky bar, the observers' root
module: list_table
---

## What does a phone card show?
- Below 768 px a card is the record's name (the first column), the first four shown columns in the Columns menu's order and hidden set (a picture and the SEO score count), then the row's buttons (owner, poll 26, `workflow/decisions-made-product-144.md`; before, every column, owner #2255). An empty cell among the four is left out and no fifth takes its place: every card of a list shows the same columns. While quick edit is on, the card shows every shown column.
- "Details" (a small quiet button, `td.pg-list-table-card-more`, the row's last cell) stands under the buttons when the row has a value the card does not show, a hidden column's too: it picks the row and opens the details sheet (`list-table-details-narrow.md`). The bar's own Details switch stays. From 768 px the cell is `display: none` and nothing changes.
- Which columns: the pure `cardColumns(columns, quick)` with the one constant `CARD_COLUMNS` (4), and `cardMore()` for the button, in `assets/js/pg_list_table.js`; `Driver.markCard()` marks a cell off the card `data-pg-off-card` and redraws the button when rows load, from `applyColumns()` (the Columns menu) and from `setQuick()` (`pg_list_table_edit.js`). The browser search skips the button. Node tests `test_list_table_js_card_columns`, `test_list_table_js_card_more` (PW4, #12967).
- A row is a block of the frame's one surface, rows split by a line, no rounded card in the frame (owner #2255, MA12 #9363). The heading is hidden; each cell is its `data-pg-label` in a fixed left column and its whole value in one column (block cell, absolute label), every value starting at the left, `text-end` and buttons too.
- A cell with no value (no text, picture, icon, field, button or link; white space and an empty wrapper count as none) is left out of the phone card, as the details panel leaves it out: `pg_list_table.js` marks it `data-pg-empty` as rows are drawn and after a quick edit. The name, the row's buttons and a quick edit field always show (PW1, #12914; before, a product card was 17 lines, four of them a bare label).
- A block value: `list-table-phone-block-value.md`.
- The row's buttons (the `actions` cell, label "Action") sit in the value column beside their label (SH7, #9734): the wide rule's 10 px sides had started them at the left edge, over the label. Offers (`data-pg-list-table="view_offers"`, a kept screen) is scoped out and keeps the old drawing until the owner sees it.
- The empty mark: the pure `cellEmpty()` and `cellShows()` (the details panel's test too) in `assets/js/pg_list_table.js`; `markEmpty()` runs on printed and loaded rows, `Driver.markCell()` after quick edit opens, closes or saves a cell (`pg_list_table_edit.js`). CSS hides `td[data-pg-empty]` in the phone block only. Node test `test_list_table_js_cell_empty_mark`.

## How does a list scroll on a phone?
- Below 768 px the page scrolls, not the frame: no `max-height`, the frame and the rows' box clip sideways only (`overflow: clip`), and the bar sticks under the top bar (`top: var(--pg-navbar-h)`) on an opaque surface while its list is on screen (PW1, #12914). The old scroll box was 279 px tall on Forms under a phone's toolbar, shorter than one record's card. From 768 px the frame fills the window as before.
- The observers that load rows (the foot) and thumbnails take `watchRoot()`: the window (null) below 768 px, `.pg-list-table-scroll` from 768 px. `watchPhone()` makes both again when the width crosses 768. `fit()` still sets `--pg-list-table-top` for the wide layout. Node test `test_list_table_js_watch_root`.
- The selection bar: `list-screen-phone.md`.

Related: docs/memory/ui/list-table-phone-block-value.md, docs/memory/ui/list-table-layout.md, docs/memory/ui/list-table-driver-browser.md, docs/memory/ui/details-panel-rule.md
