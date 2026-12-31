---
name: order-returns-in-parts-hunt
description: Bug hunt of a return in parts and its refund (2026-12-31, #23891): kept parts returned later, units that never left, a refund smaller than the goods; what was fixed, read clean and left
module: returns_kept_later
---

## What was read?
- `includes/fn/returns_kept_later.php`, `returns_kept.php`, `return_refund_unsent.php`, `return_refund_less.php`, `return_invoice_found.php`, `includes/erp/return_kept_later.php`, `return_kept.php`, `refund_cover.php` and their callers: the refund, View Return, Return an Invoice, the returns part of the API (read only).
- Played on a sandbox with the program's own functions: sets given back part by part with a discount, delivery, tax inside and on top, EUR and JPY.

## What was fixed?
- A set refunded whole and only then said to be kept in part: its part was paid a second time when it came back ([[order-returns-set-kept-amount]]).
- A given up unit refunded before the sent one was taken for the sent one: asked for again, and one unit missing from the stock ([[order-returns-unsent-units]]).
- The return invoice of a kept part could be written only in the session of whoever refunded it ([[order-returns-set-kept-part-later]]).
- A set given back part by part was credited a cent of tax too much; Profit and loss kept that cent.
- The warning of a smaller refund told to lower a quantity a kept part does not have, and was silent when a gift card paid the rest ([[erp-return-refund-hand-off]]).
- A kept part refunded, then said not to have arrived, was paid for again when it came (#23903, fixed in #23924): [[order-returns-set-kept-paid-units]].

## What read clean?
- Refunds and return invoices of all parts add up to the order's goods to the cent, whatever the order of refund and paper; the base amount of a foreign invoice too.
- The same form sent twice, a second refund, a second return invoice, more parts than are kept, a first return given back while its part is in another return, a cancelled and reissued return invoice, a paper dated before its invoice.
- Store credit for a kept part; an invoice issued after the first refund; the order's profit and Profit and loss of an invoiced order.

## What is left?
- A part refunded by hand on the order's screen, tied to no return, is not recognised: known before ([[order-returns-set-kept-part-later]]).
- Not tried: a refund through a real payment service, an exchange order, two requests at the same moment.

Related: [[order-returns-hunt]], [[toy-shop-returns-hunt]]
