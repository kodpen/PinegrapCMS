---
name: featured-new-items-ease-round
description: Edit Featured & New Items ease round (ER10): help line, "Products and groups" card, found rows with their groups, phone layout, second-round list
module: ecommerce
---

## What stopped the job "put three products on the featured list"?
- The screen drew two boxes (Featured Order, New on Date) for every product group and every product link, in one long table; nothing found a product, and nothing showed which items were featured except reading every box.
- Nothing said what to type: the Featured Order box takes a place (1 first), an empty box takes the item off.

## How is the screen laid out?
- The "Products and groups" card starts with one line of help, a search box "Find a product or group" and a segmented control All / Featured / New with counts. How the view, the search and the page are drawn and what a save posts: `ui/featured-new-items-paged.md` (#15128 replaced ER10's in-browser search).
- Above the search, "Feature a product" (the picker's product kind, ES11): a pick lists that product's rows in each of its groups, ready for a place or a date (`picker-product-kind.md`).
- A found row is shown with the groups above it (`pg_featured_new_row_groups()`), so a product in two groups can be told apart.
- An empty Featured or New view says what to do ("No item is featured yet. Choose All and type a number in Featured Order.").
- The boxes are `pg-input pg-input-sm` with widths from `.pg-fn-order` / `.pg-fn-date`; the save bar is `pg-button pg-button-fill`. The wide layout and Summary stay.
- The card is "Products and groups" (its own key: the shared "Items" read "Ürün Adedi" in Turkish). Below 576 px a row stacks (`.pg-fn-table`): name over its two boxes, each under a label; before, the name column broke names one letter a line.

## What never changed?
- The box names from `pg_featured_new_field_names()`, the token, `submit_save`, `max_input_vars_test` as the last field. The script never takes a box out of the post. Pinned by `test_featured_new_items_posted_fields_unchanged`.

## What was left for a second round?
- Drag to reorder the featured items: done in ES12, the Featured view (`chosen-list-drag-order.md`).
- Drawing every row and the empty All view were done in #15128 (`featured-new-items-paged.md`).

Tests: `tests/featured_new_items_test.php`. Related: commerce/featured-new-items-catalog-and-save.md, docs/memory/ui/panel-ease-round-rules.md
