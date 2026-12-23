---
name: quantity-box-name
description: The accessible name of a quantity box (screen reader): product page and cart widgets, order form rows, classic cart, express order and order form layouts; which name wins, what is left (#17779)
module: widgets_attrs
---

## What names the box?
- A widget's quantity box (`value:quantity`, `value:cart_qty`) prints with no name of its own. `pg_sw_name_quantity_boxes()` (`includes/fn/widgets_attrs.php`) writes an `aria-label` on the widget's finished output, so saved pages get it without the designer being opened.
- Product page (`catalog_item_view`): "Quantity". Cart row (`quantities[<id>]`): "Quantity of <product>", so two rows are told apart. Both are called in `_expand_system_widgets()`, the one door every render passes.
- Order Form widget: `pg_of_row_html()` names a bare `product_<id>` box the same way.
- Express Order widget: every row says "Quantity of <product>", a donation "Amount: <product>" (`commerce/express-order-field-labels.md`).
- The words come from `pg_sw_quantity_label()` and `pg_sw_amount_label()`, in the language of the page (`lang()` at render).
- The product is the short description, else the name, else the name stored with the line (`pg_sw_order_line_names()`); it is one query, made only when a box has no name.

## Which name wins?
- The layout's own: a label by `for` or around the box, `aria-label`, `aria-labelledby` or `title` that says something (`pg_sw_unnamed_inputs()`). An empty label or a blank `aria-label` names nothing. A placeholder is not taken as a name.
- The label is looked for in the widget's own output, not elsewhere on the page.
- A donation row's box is an amount box by then (`donations[<id>]`, "Amount") and is not touched.
- The cart starters (`_pg_st_cart_qty()`) carry no `aria-label`: a fixed "Quantity" would win over the row's product. A cart saved from an older starter keeps "Quantity" until that attribute is removed.

## What do the classic layouts print?
- `includes/templates/shopping_cart.php`, `express_order.php` and `order_form.php`: `aria-label` "Quantity: <product>", and "Amount: <product>" on a donation. Their "Qty" label is `visible-xs-inline-block`: hidden on a wide screen, where the box had no name at all, and the same in every row on a phone.
- It is written as two prints, not one `lang()` with a variable: the layout converter reads `h(lang('…'))` and `h($item['…'])`, and drops the other form as an unknown value (`tests/layout_convert_test.php`).
- A site's own edited layout file is not changed.

## What do the older system layouts print?
- `get_order_form.php`: "Quantity of <product>" and "Amount: <product>" in the list; with the drop-down, and in `get_catalog_detail.php`, the visible "Qty:" is the box's label (`quantity_<page id>`).
- `get_shopping_cart.php` and `get_express_order.php` print table cells with no label tied to the box, so each box says "Quantity of <product>" or "Amount: <product>" itself (#18350).

## What is left?
- A donation in the cart widget says only "Amount" (`widgets_cart.php`).
- The Order Form starter's label says "Qty" in every row; it is the layout's own, so it wins.

## How was it checked?
- `tests/quantity_box_name_test.php`; the browser's accessibility tree on a sandbox, in English and Turkish, at 1440 and 390 px.
