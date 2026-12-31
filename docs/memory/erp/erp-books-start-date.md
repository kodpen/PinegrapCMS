---
name: erp-books-start-date
description: Accounting switched on in a shop that sold for years: the day the books start, the order mark "Invoiced outside Pinegrap", which orders are still to be invoiced and who asks
---

## Which orders are still to be invoiced?
- One answer, `includes/erp/books_start.php`: a complete or exported order with no invoice here, placed on or after the day the books start, not marked "Invoiced outside Pinegrap" and not goods sent again at no price (`sent_again`, `commerce/order-sent-again.md`). In PHP `erp_order_to_invoice()` and `erp_order_kept_out()`, in SQL `erp_order_to_invoice_sql('waiting' | 'before' | 'outside')`; a test holds the two together.
- A new screen, report or job that counts or offers an order without an invoice asks there, never `erp_invoice_id = 0` alone. So does the delete of a contact (`core/contact-delete-refusals.md`).

## What is the day the books start?
- Site Settings › Accounting › Web orders, "The day the books start": the `config_text` row `erp_books_start_date` (Y-m-d; no row = no day, every order waits as before). Read and written only by `erp_books_start_date()` and `erp_books_start_save()`, which logs the change (site log, ERP audit trail).
- The day begins at midnight of the site's own time zone. A day to come is allowed: until then no order placed waits for an invoice.

## What is the mark?
- `orders.erp_invoiced_outside` (0 or 1). Set and taken back on the order's Invoice and delivery documents card, and for many orders on `erp_orders_to_invoice.php` ("Orders without an Invoice", reached from Invoice an Order). `erp_orders_mark_outside()` writes it and logs the order numbers, fifty a line, in the site log and the ERP audit trail.
- Only a finished order with no invoice here takes it. The same list writes one invoice for several orders: `invoice-several-orders-door.md`.

## Can such an order still be invoiced?
- One before the day: yes, from its order screen, unasked. A marked one: from its order screen only, after a question (action `invoice:outside`, so a page drawn before the mark cannot issue it); the invoice takes the mark off.
- `erp_invoice_from_order()` refuses a marked order for every other caller (Invoice an Order, a delivery note, the till); the API answers 409 `order_invoiced_outside`.
- The automatic invoice leaves both alone with the reasons `before_books` and `invoiced_outside`: no log line, no bell.

## What do the reports do with them?
- Profit and loss, "Count orders without an invoice": an order before the day is never counted, as the purchases and expenses of that time are not in the books and its sale alone would read as profit; the screen says how many. A marked order is counted: it was sold, and what it cost is in the books; the mark only says who wrote its invoice.
- VAT report: neither is in the "have no invoice" warning; each kind has a line of its own with its tax, since the tax of an outside invoice is still to be declared from that invoice.
- Delivery Notes, "Not yet invoiced": a note of either kind of order is not in it and shows why.

## What else reads the mark?
- The unpaid transfer sweep (`job.php`) does not cancel a marked order: it has an invoice, as one invoiced here.
- The account's credit limit at checkout: a marked order on account no longer holds the limit; one before the day stops holding it once the account's opening balance is dated on or after the order's day, since the balance holds the debt then (`erp_storefront_opened_sql()`).
- The personal data erasure names the person's orders that still wait, before it takes the contact off them (`core/erasure-open-books.md`).

Related: docs/memory/erp/erp-auto-invoice.md, docs/memory/erp/erp-start-mid-year-hunt.md, docs/memory/erp/erp-profit-report.md
