---
name: order-returns-december-hunt
description: Bug hunt of whole returns after December 2026's changes (kept period, kept parts, counter sales), from the request to the money and the stock: fixed, clean, left
module: returns_kept, return_exchange
---

## What was walked? (#24019)
- Whole returns after #23721, #23720, #23787, #23924 and #23935, on a sandbox with the program's own functions, the API and the browser: page, mails, panel, API, money and stock side by side.

## What was fixed?
- An exchange order made before the goods came back takes the set's whole worth, so a part the buyer then kept stands at 0. That order cancelled, the refund (and a second exchange) gave the kept part's money too: 52.80 for a set whose mug of 17.60 stayed with the buyer.
- The wanted size or colour stood in the shop's language on a translated page, its form and in every return mail.
- A rehearsal of a kept part's return (`X-Dry-Run`, both APIs) named its line twice, once empty.
- An assistant that proposed a return where only kept parts are left was answered with an empty list; it now reads that they are recorded on the order's screen.

## What does a cancelled exchange order do to the kept parts?
- `pg_return_kept_exchange_changed()` works `kept_amount` out anew at its cancel and at its restore, never above what the order leaves of the return. It hangs on `pg_accounting_sync_exchange_changed()`, the one call both events make.
- A part that came back and was settled meanwhile keeps its amount, and so do the other units of that line: known limit, two kept, one settled at 0, then the cancel gives the set in full and the last unit nothing.
- A return whose return invoice stands gives what the paper credits.
- A part refunded after the cancel holds the order back: restored, it would take that money again (`pg_order_return_paid_parts_spent()`).

## What read clean?
- A set returned in three goes with a part kept, then the part: coupon, tax beside and inside the price, EUR, JPY, a gift card part, store credit, a guest, a counter sale. Refunds add up to the order, the stock ends where it began.
- The order cancelled and restored at each of nine points of such a return, with the sent goods put back into stock or not.
- A period cut from 60 to 14 days after the sale: page, panel and API name one last day; an exchange order keeps the period of its own day.
- Turned down and asked again, the same form twice, closed while its parcel was on the way and then here, refunded without the goods, fewer parts than asked, a statement of withdrawal with a part kept.
- Exchange, the exchange's own return and a third order; its difference paid and not paid.

## What was left?
- Not tried: a refund through a real payment service. Issued ERP invoices: `shop-new-year-untried-hunt.md`.

Tests: `tests/returns_kept_amount_test.php`, `tests/order_return_paid_test.php`, `tests/return_exchange_test.php`.

Related: [[order-returns-in-parts-hunt]], [[order-exchange-press]], [[order-return-period-kept]], [[order-returns-set-kept-part-later]]
