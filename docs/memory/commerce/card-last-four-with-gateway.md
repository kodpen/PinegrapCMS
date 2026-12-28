---
name: card-last-four-with-gateway
description: With a payment gateway chosen an order keeps the card's last four digits: where the panel names the orders staff bring to that, who may, what is asked first and what is kept
module: order_card_data
---

## What is the rule?
- With a payment gateway chosen, an order keeps the card's last four digits. Without one the number is what staff charge from, and nothing is named or asked.
- Staff remove the card data. No job and no update step does it: a removal cannot be taken back.

## Which orders are named?
- `pg_order_card_data_kept_where()` (`includes/fn/order_card_data.php`) alone says it; the count, the list's filter and the action read it. It stands beside `pg_order_card_data_sweep_where()`, the hourly sweep's: no order is in both for its number, and one with an amount still to charge is in neither.

## Where does the panel say it?
- System Status: the "Card Data" line with the count, not scored, worked out with the rest every ten minutes. The maintenance scan lists it but does not tell it (`pg_maintenance_scan_untold_ids()`), as the bell does.
- The bell: one row in all (`order_card_data`), for administrators; an application needs `orders:read`. It is shown while the last count is above none and a gateway is chosen, with today's figure, and reads one `config_text` row, never the orders.
- Both open View Orders with `card_data=kept` from the oldest order on. A line above the list says that the filter is on; "Show every order" takes it off.
- Both go when none is left: Remove Card Data for Selected counts again, and so does the filtered list when it is empty.

## Who may?
- Card data is removed from an order by somebody who may view card data: `pg_order_card_data_open_to()`, the rule of `pg_card_number_for_user()`. It holds for every order with a full card number or a security code, with a gateway or without.
- `pg_order_card_data_split()` is the one place that says which selected orders are taken; the question (`view_orders.php`) and the action (`edit_orders.php`) both ask it. The right is the person's, not the order's: all of the selection or none of it. Only orders that hold card data (`pg_order_card_data_held_where()`, the SQL of `pg_card_data_needs_clearing()`) are counted as left out.
- A filter compares the value the screen shows to that person: `pg_order_card_number_sql($user)` is what the Card Number filter of the Orders list compares (`orders-filters-one-module.md`). The Order Report's compares the last four digits for everybody (`card-number-filter-last-four.md`).
- For anybody else the filter does nothing and the list does not draw Remove Card Data for Selected. A request that comes anyway is refused by the question and by the action: the text names the right by its label on Edit User ("View card data") and says how many of the selected orders hold card data.
- The order status move, the export and the hourly sweep clear card data by themselves and ask nobody.

## What does the question say?
- "Remove Card Data for Selected" asks the server first (`card_data_question`): the number of orders of the whole selection, also over the whole range of the list, and that a subscription charged by hand from such a number needs another card afterwards. Then each order goes through `pg_order_card_data_clear()`, with its audit line.
- Refused, the answer carries `refused` and the dialog has Close alone (`pgConfirm()`'s `refused`).

## What is kept in config_text?
- `order_card_data_left`: the last count, the oldest order's date for the link, and `told` once the bell row was written. A count that falls to none and rises again shows the same row, never a second one. No day is kept: the line stays for as long as there is such an order.

Tests: `tests/order_card_data_test.php`.
Related: docs/memory/commerce/card-data-manual-processing.md, docs/memory/commerce/card-orders-without-payment.md
