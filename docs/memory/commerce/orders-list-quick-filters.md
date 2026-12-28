---
name: orders-list-quick-filters
description: All Orders quick filters (Awaiting payment, To ship, Shipped, Delivered): SQL held equal to the pills by an SQLite test, counts over the other filters (#11208)
module: order_list
---

## What do the quick filters list?
- A segmented control (`pg-seg pg-seg-wrap`) under the bar, above the figure strip, each with its count (`pg_order_list_quick_html()`). Below 768 px it is one line that scrolls sideways, no scrollbar (`.pg-seg.pg-seg-wrap.pg-orders-quick`, #13286); it had wrapped to two or three rows.
- Awaiting payment: `pg_order_awaiting_payment()` (bank transfer, a card to be charged (`card-to-be-charged.md`) or a pending method, `paid_at = 0`, complete or exported) with a total above zero, as the Payment pill. Off (`1 = 0`) before `orders.paid_at`.
- To ship: complete or exported, not awaiting payment (an unpaid cash-on-delivery order is under both, `cash-on-delivery-pick-pack.md`), with an address that has a unit left to send, whatever the other addresses say; beside a parcel that left, while the rest is in the shop (`order-shipped-from-facts.md`). An address with only advance orders is not to ship before their day (`preorder-said-everywhere.md`).
- Shipped, Delivered: the order's Shipping pill reads Shipped (every address shipped, not all delivered), Delivered (every address delivered); an address refunded whole unsent is not asked.
- "Waiting for proof approval" and "No certificate on file" stand after them, each drawn only while an order is on it or it is on (`order-line-proofs-panel.md`, `order-no-certificate-on-file.md`).

## How is the SQL written?
- `pg_order_list_quick_sql($code, $today, $paid_known, $status_ready)` (`includes/fn/order_list.php`): correlated `EXISTS` over `order_items` (the addresses the lines point to) and `shipping_tracking_numbers`, written for MySQL and SQLite both.
- A parcel without a number is not one, nor is a bought label that has not moved (`units-to-send.md`); an unknown parcel status reads as created; before the parcel `status` column no parcel is delivered, as `pg_order_list_addresses()`.
- `tests/order_list_quick_test.php` runs each filter and the counts query on SQLite over sample orders and compares them with `pg_order_view_states()`; a change to the pill rule must change the SQL with it.

## How does it work with the other filters?
- Kept as `quick` in the screen's session (`?quick=to_ship`; `?quick=` is All), as the status select is. Its condition is added to `$sql_type`, so the list, the strip, Summary and the exports follow it.
- The counts are of the period and the other filters without the quick one; they come out of the figures query (`orders-over-years-speed.md`), over more than 50,000 orders after the page (`orders-over-years-late-counts.md`).

## Where else is "To ship" counted?
- The main menu's Orders row (MB3): a red count of the orders "To ship" keeps over every period and filter, hover "{var:1} order(s) to ship", and a "To ship" entry under All Orders while the count is above zero.
- `pg_order_to_ship_menu_count()` runs `pg_order_to_ship_menu_sql()` (the same rule asked of each line, `pg_order_list_quick_sql('to_ship_line', …)`, never a copy) once a minute for the whole site (`ui/main-menu-counts-kept.md`): it reads every line (`to-ship-count-speed.md`).
- The entry opens `pg_order_to_ship_menu_url()`: `view_orders.php?reset=true&quick=to_ship`, plus a start date on the oldest order to ship when that is older than the default month, so the list shows what the menu counted.

## How are the labels written in Turkish?
- Sentence case, as the panel's other tab rows: Tümü, Ödeme bekleyen, Gönderilecek, Sevk edildi, Teslim edildi. The shared key "Delivered" was "Teslim Edildi" and broke the row (#12610); a test in `tests/order_list_quick_test.php` keeps all five in sentence case.

Related: docs/memory/commerce/orders-list-columns.md, docs/memory/commerce/orders-list-figure-strip.md, docs/memory/commerce/order-screen-head.md
