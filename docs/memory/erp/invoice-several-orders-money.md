---
name: invoice-several-orders-money
description: Money on an invoice of several orders: who is marked paid, the refusal of Payment Received, a service's payment, reminders, late fee, credit limit, store credit, which reader to ask
module: order_payment_received
---

The three rules are in `invoice-several-orders.md`; this file says how the code keeps them.

## Who is marked paid and opened again?
- `includes/erp/settlement.php`: paid in full, every order of the invoice but one given back in full goes through `pg_order_mark_paid()`, so mail, status, stock and points happen once for each. Part paid: none.
- A receipt taken back opens each of them, but one given back in full, by `pg_order_unmark_paid()`, whose own gate leaves an order a card service took money for.
- A service never marks a waiting Offline Payment order (`pg_payment_notify_outcome()`: only the PayPal or Stripe payment it left pending), so an order it did mark keeps its `paid_at`.
- What one order received reads 0 until the invoice is paid, then its total less what was credited before.

## Where is a payment on one of the orders refused?
- `pg_order_shared_invoice_refusal($order_id, $numbered)` is the one sentence; empty when the invoice is of one order, cancelled or paid. The number is named only to who may open invoices.
- The order's and the form's screens draw it, with **Open the invoice**, instead of their payment button (`pg_order_shared_invoice_refusal_html()`), and check again on the press, as the page may be old.
- Asked by the order's screen (Payment Received, a part), the form's screen, the Workspace cards and the API (`409 shared_invoice`). The bulk Payment Received counts such orders among those left and asks no sum for them.

## What happens when a service reports one of them paid?
- `erp_auto_receipt_for_order()` skips it as an order on account. `erp_auto_receipt_shared_note()` is the notice on the order's ERP card; `erp_auto_receipt_shared_waits()` ends it when the invoice has a receipt of the order's own amount, or one of the sum of its paid orders.
- `erp_overdue_shared_reductions()` and `erp_credit_paid_parts()` take the paid orders' totals off. Those totals and the receipts booked are the same money, so the larger is taken off, never both. Goods that go back are off from the return's day, their order from its own.
- So do a bank line and the e-mail.
- The aging list and the invoice keep the whole open sum: the books have no receipt.

## What does the customer read in My Invoices?
- One row, open by what the reminders ask: the unpaid orders' totals, never more than is open (`erp_storefront_documents()` over `erp_overdue_unpaid_documents()`); an invoice dated after today too.

## Whose is store credit given on such an invoice?
- One order's: the caller of `erp_store_credit_given()` names `order_id`; without it, or with one not on the invoice, nothing is given. The entry is `doc_type` `store_credit_order` and `doc_id` the order.

## Which reader does a money file ask?
- Which orders: `erp_invoice_orders()`, for a list `erp_invoices_orders()`. The order of an invoice of one: `erp_invoice_one_order()`, in SQL `erp_invoice_one_order_sql()`.
- An invoice one of whose orders meets a condition: `erp_invoice_has_order_sql($alias, $where)`, the condition written over `its_order`.
- An order's invoice: `erp_invoice_of_order()`, in SQL `erp_invoice_of_order_sql()`. Whether it is shared: `erp_order_shared_invoice()`, `erp_order_shares_invoice_sql()`, `erp_invoice_is_shared()`.
- One order's total on it: `erp_invoice_order_total()`; its part of what was received: `erp_order_money_own_rows()`. `erp_order_money_rows()` keeps all receipts of the invoice, which the order card's Refund step counts over all its orders.
- `tests/erp_shared_invoice_money_test.php` fails when a file of this group compares `erp_invoices.order_id` itself; selecting the column to hand the row to a reader is fine.

Related: docs/memory/erp/invoice-several-orders.md, docs/memory/erp/erp-invoice-settlement.md, docs/memory/erp/erp-auto-receipt-on-payment.md, docs/memory/commerce/orders-bulk-payment-received.md
