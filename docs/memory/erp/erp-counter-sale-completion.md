---
name: erp-counter-sale-completion
description: Counter sale completion in pg_local_order_complete() (shared with the API): claim and numbering order, the invoice with the ERP on, receipts and split payment, the cash right, failures as warnings.
module: local_order
---

## Where does a counter sale complete?
- `add_order.php` is a screen of JSON actions (`complete` / `complete_order`, token checked once before the dispatch); `local_sale_complete($user, $input)` (`includes/local_sale.php`) hands the session's cart order and picked customer to `pg_local_order_complete($user, $order_id, $customer, $input)` in `includes/fn/local_order.php`, which reads no session, so the external API's `POST /orders` runs the same steps (PR #6107). The screen then lets the cart go (also on code `completed`) and remembers the payment.
- `pg_local_order_check()` holds every refusal before a write (empty, `pg_local_order_line_errors()`, cash short, split parts, the credit limit); a dry run stops after it.
- Order of work: the check (stock again since another till may have sold the last units) → the order claimed with `UPDATE … SET status = 'complete', type = 'local' WHERE status = 'incomplete'` (a double click or a second tab gets "already completed") → order number (`local_sale_next_order_number()`, the `next_order_number` lock) → line VAT into `order_items.tax_total` (`tax = 0`) and the totals into `orders` →
- … each line's site checkout stages, `pg_order_complete_lines()`, for the buyer's account (counter-sale-site-line-stages) → `order.created` announced → with the ERP on, the invoice and the money.
- Once claimed the sale stays completed: a failed invoice or receipt comes back as a warning on a completed sale, never as a sale undone. A failed invoice is retried with the `issue_invoice` action (`local_sale_issue_invoice()`).
- A failed invoice records no payment either (receipts go against the invoice): the done card says so with a second warning, `pg_local_order_payment_unrecorded_warning()` (not for Collect later, a total of 0 or an operator without the cash right); the retry issues the invoice only (PR #12722).

## When is the invoice issued?
- With the ERP on (`local_sale_erp_on()`), for every counter sale, whoever rings it up: `erp_invoice_from_order()`. A sale with no customer is billed to the walk-in account (erp-local-sale).
- A buyer whose card lacks what the e-document provider needs still gets the invoice; operators with the ERP right see a warning naming the fields.

## How is the money recorded?
- `cash`, `card`, `transfer`, `cheque`, `other` post one receipt for the invoice's total into the chosen till (`erp_post_receipt()` with `invoice_id`); `later` records nothing and the amount stays owed on the account; `split` posts up to two parts (`local_sale_split_parts()`, checked before the sale is claimed), each closing its share, the rest stays open.
- Recording money needs the cash right: `local_sale_can_cash()` = the ERP right without the read-only right (`local_sale_can_erp()`) plus `manage_erp_cash` (role < 3 always).
- Without it, or with no till set up, the payment card offers two choices (`local_sale_can_record()`, `local_sale_pay_choices()`): "Paid now" (sent as `cash`, chosen at the start) and "Collect later", weighed and holding paid access as for anybody. A sale paid now stamps `orders.paid_at`: `erp-counter-paid-at.md`.
- The method and till are remembered for the next sale in `$_SESSION['ecommerce']['local_sale_payment']`; a split and Collect later fall back to cash (`local_sale_next_method()`, and `nextSaleMethod()` on the done card), since the next sale starts with no customer. Before PR #12722 Collect later stuck: a walk-in buyer's cash went unrecorded, owed by the walk-in account.
- A till that cannot hold the money gives way to the first of the right kind (`local_sale_start_till()`, `pickTill()`); one picked by hand stays while it fits. Before PR #23379 cash after a split went to the card terminal.
- The amount received only works out the change; it is never stored.

Related: docs/memory/erp/erp-local-sale.md
