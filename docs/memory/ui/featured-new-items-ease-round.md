---
name: featured-new-items-ease-round
description: Edit Featured & New Items ease round (ER10): search over the item rows, the All / Featured / New view, rows hidden but still posted, what was left for a second round
module: ecommerce
---

## What stopped the job "put three products on the featured list"?
- The screen draws two boxes (Featured Order, New on Date) for every product group and every product link, in one long table; nothing found a product, and nothing showed which items were featured except reading every box.
- Nothing said what to type: the Featured Order box takes a place (1 first), an empty box takes the item off.

## How is the screen laid out now?
- The "Products and groups" card starts with one line of help, a search box "Find a product or group" and a segmented control All / Featured / New with live counts (`assets/js/featured_new_items.js`).
- Search and view only hide rows (`row.hidden`); every row's two boxes stay in the form and are posted, as the save reads them (`pg_featured_new_item_posted()`). A found row is shown with the groups above it (`pg_featured_new_row_groups()`), so a product in two groups can be told apart.
- The view is redrawn when the view or the search changes, not while a box is typed in, so a row never vanishes under the cursor; the counts follow what is typed.
- An empty view says what to do ("No item is featured yet. Choose All and type a number in Featured Order.").
- The boxes are `pg-input pg-input-sm` with widths from `.pg-fn-order` / `.pg-fn-date`; the save bar is `pg-button pg-button-fill`. The wide layout and Summary stay.
- The card is "Products and groups" (its own key: the shared "Items" read "Ürün Adedi" in Turkish). Below 576 px a row stacks (`.pg-fn-table`): name over its two boxes, each under a label; before, the name column broke names one letter a line.

## What never changed?
- The posted field set: the box names from `pg_featured_new_field_names()`, the token, `submit_save`, `max_input_vars_test` as the last field. The search box has no name. Pinned by `test_featured_new_items_posted_fields_unchanged`.

## What was left for a second round?
- A product chooser (a picker kind for products) to add an item to the featured list without finding its row; the picker has no product kind yet (`picker-overview.md`).
- With thousands of products the page still draws every row and posts every box (max_input_vars).
- Drag to reorder the featured items instead of typing places.
- With no product at all, All shows only the root group's row and no line saying there is nothing yet.

Tests: `tests/featured_new_items_test.php`. Related: commerce/featured-new-items-catalog-and-save.md, docs/memory/ui/panel-ease-round-rules.md
