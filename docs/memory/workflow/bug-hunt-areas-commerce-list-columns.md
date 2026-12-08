---
name: bug-hunt-areas-commerce-list-columns
description: Bug hunt of the orders, gift cards, key codes and shipping methods list columns in the browser list (2026-12-08): what was fixed, what read clean, what was left
module: commerce_list
---

## Which area and files?
- The columns of the four commerce lists printed whole in the browser list: headings, values, money and date formats, sort values against the toolbar's sort menu, quick edit cells and their answers, escaping, an empty list.
- Files: `includes/fn/commerce_list.php`, `view_orders.php`, `view_gift_cards.php`, `view_key_codes.php`, `view_shipping_methods.php`, and the cell and answer code they call (`gift_card_list_edit.php`, `key_code_list_edit.php`, `shipping_method_list_edit.php`, `order_list.php`, `pg_order_quick_update()` in `ecommerce.php`).

## What was fixed?
- A gift card or shipping method changed in place kept its old place when the list was sorted again: the quick edit answer gave no new sort value (`pg_gift_card_quick_saved()`, `pg_shipping_method_quick_saved()`), so a changed balance, rate, date or Last Modified sorted by what it was before. Both answers carry `sort` now, as the key code answer already did.
- An order's status changed in place (Complete / Exported) sorted by its old status: `pg_order_quick_update()` answers `sort` now.
- An incomplete order's Total cell shows the cart's total but sorted as 0: the sort value is the amount shown (`pg_order_list_amount_minor()`).
- A key code whose offer code two offers share was printed twice (two rows with the same id: the row count, the selection and quick edit hit a doubled row). The list query joins one offer per key code, a running one first (`pg_key_code_list_sql()`), so the code's colour says whether it works at checkout.

## What read clean?
- Headings match the sort menus; a column the screen does not sort by is not sortable; quick edit columns get their inputs; the open link of each row.
- Money cells sort by minor units, dates by Unix time, flags by 0/1; customer-typed values (names, notes, recipient, tracking code, member id, affiliate code, method name and message, offer message) are escaped.
- An empty list is the driver's own empty state.

## What was left?
- Orders in another currency sort by their own minor units, as the toolbar's sort by `orders.total` does; sorting them by the base amount would change both sorts and was not done here.
