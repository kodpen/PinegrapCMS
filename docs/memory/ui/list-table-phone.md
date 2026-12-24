---
name: list-table-phone
description: A list on the table driver below 768 px: the phone card (name, the four columns the list names or else its first four shown ones, buttons, "Details"), empty cells left out
module: list_table
---

## What does a phone card show?
- Below 768 px a card is the record's name (the first column), four columns (a picture and the SEO score count), then the row's buttons (owner, poll 26, `workflow/decisions-made-product-144.md`; before, every column, owner #2255). An empty cell among the four is left out and no fifth takes its place: every card of a list shows the same columns. While quick edit is on, the card shows every shown column.
- "Details" (a small button, `td.pg-list-table-card-more`, the row's last cell) stands under the buttons when the row has a value the card does not show, a hidden column's too: it picks the row and opens the details sheet (`list-table-details-narrow.md`). The bar's own Details switch stays. From 768 px the cell is `display: none` and nothing changes.
- Which columns: the pure `cardColumns(columns, quick, model)` with the one constant `CARD_COLUMNS` (4), and `cardMore()` for the button, in `assets/js/pg_list_table.js`; `Driver.markCard()` marks a cell off the card `data-pg-off-card` and redraws the button when rows load, from `applyColumns()` (the Columns menu) and from `setQuick()` (`pg_list_table_edit.js`). Node tests `test_list_table_js_card_columns`, `test_list_table_js_card_more` (#12967).
- A row is a block of the frame's one surface, rows split by a line, no rounded card in the frame (owner #2255). The heading is hidden; each cell is its `data-pg-label` in a fixed left column and its whole value in one column (block cell, absolute label), every value starting at the left, `text-end` and buttons too.
- A cell with no value (no text, picture, icon, field, button or link; white space and an empty wrapper count as none) is left out of the phone card, as the details panel leaves it out: `pg_list_table.js` marks it `data-pg-empty` as rows are drawn and after a quick edit. The name, the row's buttons and a quick edit field always show (#12914).
- A block value: `list-table-phone-block-value.md`.
- The row's buttons (the `actions` cell, label "Action") sit in the value column beside their label (#9734), All Offers too (#18748).

## Which four columns does the card show?
- A list may name them: `'card' => true` on the column's spec (`pg_list_table_column()`). While the person keeps the list's own order the card shows the marked columns alone, in the list's order: at most four, never a hidden one, and fewer marks are not filled up.
- Who has moved a column or hidden one in the Columns menu gets the first four shown columns in that menu's order; so does a list that marks none. Showing a further column, or putting everything back, keeps the marks. The pure `ownOrder(columns, model)` decides.
- Why (architect, 2026-12-24, inside poll 26): Orders' card had no total, Products' no price, and an open invoice looked like a paid one.
- Marked: Orders date, customer, status, total; ERP Invoices account, direction, status, total; Products picture, name, price, enabled. Another list marks only with a reason seen on a phone. The desktop table, a stored view and an export do not read the mark.

## In what order does a new list put its columns?
- The first four after the name are what a person reads to act: who or what, when, how much, which state. Ticks (`kind => 'check'`, empty when off) and columns only some rows fill come after them; at most two of the four are ticks. `tests/list_card_columns_test.php` holds this for every printed list and names the cards of Comments (Message, Submitted, Published, Rating), Users, Shipping Methods and Cash and Bank. A person who moved a column keeps their own order.

Related: docs/memory/ui/list-table-phone-scroll.md, docs/memory/ui/list-table-phone-card-values.md, docs/memory/ui/list-table-phone-block-value.md, docs/memory/ui/list-table-layout.md, docs/memory/ui/list-table-driver-browser.md, docs/memory/ui/details-panel-rule.md
