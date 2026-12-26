---
name: print-order-header-facts
description: The printed order (print_order.php) carries the order screen's tax number, on-account, unpaid and cancelled state, order codes, installments and gift cards
---

## Which order screen facts does the printed order carry?
- Billing column: the tax number (`VKN / TCKN` on a Turkish store) and `Tax Office` the order goes by (`pg_order_tax_joined()`: its own, else the contact's), each only with a value.
- Payment: an order with `erp_on_account = 1` reads "Put on account" (stored as `Offline Payment`) in the header and in the payment card.
- Status line: "(Awaiting bank transfer)", "(On account)" or "(Payment pending on PayPal)" while unpaid, through `pg_order_awaiting_payment()` / `pg_order_payment_pending()`, only when the row has `paid_at`; a cancelled order adds its reason and time. These are read right after the first fetch, before `$row` is reused.
- Header payment block (`$output_print_payment`): method, special offer code, applied offers (`order-screen-applied-offers.md`), reference code and currency print even without a payment method (a free order's offer code); currency only with multi-currency on and a stored code.
- A counter sale (`type` `local`) is the paper its customer takes home: "Sold by" in place of "User", no IP address (the till's), and its payment from the receipts the order screen reads (`pg_order_view_counter_receipts()`): Paid at the counter, Partially paid or Unpaid, each payment by its method, "Still to be paid" (`pg_order_print_counter_payment()`). The till's name stays off it. Before #20256 it said nothing of the money.
- Totals: "Number of Installments" above the installment charge.
- Applied gift cards: an "Applied Gift Cards" heading ("Store credit" when every card is credit); the "Givex Auth #" row only for Givex cards (`givex != 0`).
- Recurring lines: `lang('No limit')`, not the literal `[no limit]`.
- The product form heading closes with `</div>`; a stray `</legend>` left the form answers inside the uppercase heading.
- Item tables: the heading row is a `<thead>` (repeated on each printed page) with `scope="col"` headings, the rows a `<tbody>` (#8528).

## How is it checked?
- `tests/print_order_parity_test.php` (source pins); a counter sale opened on a sandbox at 390 and 1440 px.

Related: docs/memory/commerce/print-order-shipping-card.md, docs/memory/commerce/order-view-screen-rows.md, docs/memory/ui/print-views-light-paper.md
