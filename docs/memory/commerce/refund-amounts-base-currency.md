---
name: refund-amounts-base-currency
description: Refund and cancel amounts on the dashboard 'To refund' lane, the order screen and returns: never in orders.currency_code; a market order's rows in its charged currency, the lane's sum in base
---

## Which unit are a web order's refund amounts in?
- `orders.total`, `gift_card_discount` and `refunded_amount` are in the store's base currency: every payment driver charges `BASE_CURRENCY_CODE`.
- `orders.currency_code` is only the currency the visitor was shown prices in (written from `VISITOR_CURRENCY_CODE`, rewritten by `update_currency.php`). It is no unit for the stored amounts; only the order screen's Currency row shows it.
- Marketplace orders are the exception (their `currency_code` is the real unit), but they never get a `refund_status` and have no gift cards, so they never reach the texts below.
- A market's order (`charged_currency` not the base) keeps its amounts in that charged currency and can be cancelled into a waiting refund like any web order.

## Where is this applied?
- Dashboard Operations Desk, 'To refund' lane (`pg_dashboard_ops_refunds()`, `includes/dashboard/widgets/widget_9.php`) and the new dashboard's Operations card (`includes/dashboard/v2/cards/ops.php`): one `COUNT/SUM` over the waiting refunds, each order converted with `pg_order_base_sql()`, printed with the base symbol; no `GROUP BY currency_code`, the old "In several currencies" sub-line is gone.
- Each row of both lanes names what that order owes in its own charged currency, `pg_order_money($row, owed)`; `pg_dashboard_ops_refund_list()` reads `charged_currency` for it. Before, a €50 market order's row read ₺50,00 (tests/dashboard_v2_ops_test.php).
- `view_order.php`: the Refund Pending banner, the "Mark refund as processed" dialog amount, the gift card sentence, the cancel dialog's refunded / remaining note, the payment refund dialog and the Totals card print in the order's own currency (`pg_order_money_symbol()`, commerce/order-currency-screens.md), which is the base currency for every web order so far.
- The gift card notice after the order screen's cancel, the orders list's row Cancel (`cancel_order.php`) and bulk Cancel Selected (`pg_order_bulk_cancel_refunds()`'s `gift_card_amount`) are in base money: each order's part at its rate, `pg_order_gift_card_owed_base()`, so orders in different currencies add up (PR #17079).
- Returns (`includes/fn/returns.php`, `view_return.php`): a return's refund is in the order's charged currency, so `pg_return_money_text($cents, $order)` names it with `pg_order_money()`.
- That covers the customer's "Your refund was made" mail, the View Return Payment Refund card, Refunded row and line prices, the refund notices (`pg_return_refund()`'s `amount_text`), the "can give back at most" error and the refund log line.
- The lines of an unclear or refused refund too: `pg_return_refund_unclear_lines()` and `pg_return_refund_refused_line()` take the order's row (#17549).
- `pg_return_refund_plan()`'s `order` is a cut-down row; it must hold `charged_currency`, or all of these read as base money.
- The order screen's notice after "Give it as store credit" names the refund with the order and the credit in base; PayTR's refund log line writes the order's currency code after the figure.
- Store credit stays base and is named without the order. Before, a €50 market order's refund mail read ₺50,00 (tests/return_refund_currency_test.php).
- Personal data export, the PDF summary's Orders table (`_pg_privacy_export_order_currency()`, `includes/fn/privacy_export.php`): the total carries `BASE_CURRENCY_CODE`, or `currency_code` on a marketplace order. Before, it printed `currency_code` for every order (#7148, `tests/privacy_export_test.php`).

## What was the symptom?
- A 1.200 TL order whose buyer browsed in EUR read "1.200,00 EUR" in these texts, and two buyers with different display currencies made the lane say "In several currencies" instead of the sum. Pinned by `tests/refund_amounts_currency_test.php`.
