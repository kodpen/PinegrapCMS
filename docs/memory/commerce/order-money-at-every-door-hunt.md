---
name: order-money-at-every-door-hunt
description: Bug hunt of one order's money (paid, refunded, owed) read on the orders list, View Order, My Account, papers, mails, API, dashboard and by the Assistant (2026-12-31): what was fixed, clean, left
module: order_page_facts, ad_conversions_ga4
---

## What was the area?
- One order's money after an ordinary life, read at every place that names it: card, gift card, bank transfer, counter sale, on account; refunded by sum, by line, from the till and through a return; paid back from the ERP card; on a shared invoice; cancelled and restored; in USD and in EUR.
- 22 set lives in each currency were read on the screens. About 500 random steps then compared each figure's PHP reader with its SQL twin.

## What was fixed? (PR #23985)
- The buyer's printed order summary named the total alone, though the order page beside it said "Partially refunded" and a net total. It prints the page's words under the status and "Total Refunded", "Credited on return invoices" and "Net Total" under the total: `pg_order_print_refund()`.
- Google Analytics got the gift card part of a refund as a refund of the purchase, whose value is `orders.total` without that part: more went off than was sent. Rows of type `return_gift_card` are not read.
- A Workspace card said "$121.00 to give back by hand" of a cancelled order of which a till had paid $33.00 back for a return. It asks for the rest, $88.00, and names the part paid back (`workspace/change-order-cancel-money.md`).
- The assistant read `refunded_amount: $0.00` of an order refunded by a void or "Mark refund as processed", which write no amount. It is told "refunded in full" (`workspace/assistant-record-figures-not-read.md`).

## What read clean? (confirmed 1, 2026-12-31)
- Payment pill of the list, its search word, View Order's head; refund state; what a cancel owes; what is still to pay; what a customer spent; the dashboard's refund rows and their sum: PHP and SQL agree.
- View Order, Print Order and My Account's order page name the same refunded, credited and net sums, in the order's own currency. A gift card's balance alone is in the base currency.
- The refund e-mail, the designed order page's refund fields.
- Three orders on one invoice (USD): part paid, one returned before and after the payment, paid back, another cancelled and restored: no order takes another's money.

## What differs on purpose?
- Money paid back from the ERP card moves no `refunded_amount`: the order reads "Paid" and "Credited on return invoices". "Refund Pending" on View Order and the dashboard keeps the whole sum until the refund is marked as processed; View Order names the part paid back beside it, and on an order that stands under its payment (`order-view-erp-paid-back.md`).
- "Mark refund as processed" writes no amount, so "Total Refunded" stands nowhere for it: the word "Refunded" says it.

## What was left?
- The question before a chain of changes names an unpaid order's whole total as money that goes back: issue #23992, the file was held.
- Not tried: a real payment service. An exchange order beside these lives and a shared invoice in EUR: `shop-new-year-untried-hunt.md`.

Tests: `tests/order_page_facts_test.php`, `tests/ad_conversions_ga4_test.php`, `tests/workspace_change_order_money_left_test.php`, `tests/workspace_ai_record_figures_test.php`.

Related: docs/memory/commerce/order-paid-three-ways-hunt.md, docs/memory/commerce/order-invoice-print.md, docs/memory/commerce/refund-credit-after-till.md
