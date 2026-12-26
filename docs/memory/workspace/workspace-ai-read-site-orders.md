---
name: workspace-ai-read-site-orders
description: Pinegrap AI's read_site on orders reads as the Orders list opens (placed, newest first), names the newest order placed, a cancelled one too, and calls one without a number an open cart
---

## Which orders does a list read, and in which order? (bug #17369)
- As the panel's Orders list opens (`view_orders.php`): status Complete or Exported, newest placed first (`ws_ai_reads_list_view()` sends `status=complete,exported` and `sort=placed_desc` to `orders.list`). A status the model names replaces the status; the sort stays. The Site API's own default (every status, oldest first) is unchanged for Claude and apps.
- Before: the read sent no status and no sort, so "the last 5 orders" came back with orders not completed and the oldest first; on a test site the answer left out the newest row the person saw, without saying so.
- What the default leaves out is told: on the first page of a read without a status, two more reads (`ws_ai_reads_left_out_queries()`) count the cancelled orders and the open carts placed since the oldest row listed (any date when the list is whole), and the answer carries `left_out` (`ws_ai_reads_left_out_note()`), which the model tells the person.
- The Orders list's period (the last month) is not applied: a read asks for a number of rows, not a period.

## What is "the last order" when a cart is newer? (bug #21773)
- The newest order placed, with its state, a cancelled one too: `left_out` names the newest cancelled order and says when it was placed after every order listed. Carts are only counted: nobody placed them.
- Before: one read of incomplete and cancelled together named the newest row, nearly always a cart: "the newest is order  (incomplete…)" with an empty number, and the order cancelled an hour before was not told.
- A cart without a line is neither counted nor listed (`empty_carts=exclude`, `commerce/cart-without-lines.md`), also when the model asks for status incomplete.

## What is an order without a number called?
- An open cart. `order_number` is given when the order is placed; the model told the row's id in its place. `ws_ai_reads_carts_told()` marks such a row, in a list or read by its id, `open_cart` and says once that its id is no number.
- An order's tag is `ws_order_ref_label()` (`refs.php`): "Order #1729", "Open cart" for an incomplete one without a number, "Order" for another. Before, it read "Order #" with nothing after.
- Claude and apps are told the same in `orders.list`'s `status` parameter and the skills `orders` and `site-tour`: `status` "complete,exported,cancelled" with `sort` "placed_desc". The route itself is unchanged.

## How fast?
- 50,000 orders, 20,000 of them carts (MariaDB): the whole read 9.4 ms with one read of the left out, 9.9 ms with two. Both walk `order_date` from the oldest row listed. Only a list that is whole (ten placed orders or fewer) counts carts of any date: 32 ms for 20,000.

## Tests?
- `tests/workspace_ai_reads_test.php` (queries, lines, marks), `tests/workspace_order_tag_label_test.php`.

Related: commerce/cart-without-lines.md, workspace-ai-read-site.md, workspace-ai-search-shop-records.md, workflow/decisions-made-product-140.md
