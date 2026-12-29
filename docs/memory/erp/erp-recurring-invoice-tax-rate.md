---
name: erp-recurring-invoice-tax-rate
description: Which tax rate a repeating invoice's line takes: the product's rate of the day when it started at the product's rate, else the stored one; the mark, the unread product, the list's warning and total
---

## Which tax rate does a new invoice's line take?
- A line that started at its product's rate follows it: each new invoice takes the rate the product has on that day. The unit price stays net, so the total changes. Withholding, discount and campaign are copied as they are.
- A line without a product, or one whose rate was typed by hand, keeps its stored rate. A rate typed by hand is never changed silently, on any path.
- The product's rate is what the invoice form fills in when the product is picked: 0 when it is not taxable, else its own, or the tax zone of the account's address when it has none (`erp_product_line_rate()`, `includes/erp/products.php`, which `erp_product_for_line()` uses too).

## How does a line know that it follows?
- `erp_invoice_recurring_mark_line()` writes `tax_rate_follows` into the line in `erp_invoice_recurrences.form_data` when the repeat is started; no column. `erp_invoice_recurring_line_today()` picks the rate for the day. Both are pure (`tests/erp_invoice_recurring_tax_test.php`).
- The second tax has a mark of its own (`tax2_rate_follows`), but a product keeps no second rate and the form fills none in, so it is never set today.
- Repeats started before this have no mark and go on copying; the upgrade marks none.

## What if the product is gone?
- A deleted product, or one in the Recycle Bin: the line keeps the stored rate, the invoice is still written (and issued), and `last_error` names the line.
- A product marked as paid on the customer's behalf after the repeat was started has lost its own rate, and the zone's is not its rate: an unmarked line keeps the stored rate, as with a deleted product, and `last_error` names it. Without this the customer of a 10 % line was billed the zone's 20 %. A line marked itself follows nothing (PR #22468).
- A line with a withholding code whose product goes to 0 % is refused (withholding needs VAT): the date stays and `last_error` says why.

## What does the Repeating invoices screen show?
- A warning on a running repeat with an unmarked product line whose stored rate is not the product's today (`erp_invoice_recurring_rate_differs()`). Starting the same invoice again keeps the warning, because its line still holds the old rate and is not marked: stop the repeat and repeat an invoice that has today's rate. A marked line never causes the warning.
- The total of a running repeat with a following line is worked out at today's rate (`erp_invoice_recurrences_today()`); the cash forecast and the API's `grand_total` give the same figure. The column `grand_total` keeps the source invoice's.

Related: docs/memory/erp/erp-recurring-documents.md, docs/memory/erp/erp-recurring-invoice-run.md
