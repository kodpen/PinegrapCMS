---
name: shop-new-year-untried-hunt
description: Bug hunt of what the shop and ERP hunts of 31 December 2026 and 1 January 2027 left untried or only read: how each line was tried, what was fixed, read clean and left
---

## What is walked here?
- The lines "not tried", "only read" and "left" of the twenty-five hunts of an order's money, goods, returns, subscriptions, accounting and ERP of 2026-12-31 and 2027-01-01, the dearest for a shop or its customer first.

## How was it tried?
- Random lives on a sandbox (MariaDB, PHP 8.6) by the program's own functions, the books compared after each step. iyzico, PayTR and PayPal were stand-ins that answered over TLS at the services' own names inside the closed network: `/etc/netns/<name>/hosts`, `curl.cainfo`, and for iyzico a bind mount over its `cacert.pem`.

## What was fixed? (#24099)
- A return whose exchange order was cancelled lost its money when a unit was refunded on the order's screen: the unit came off two returns ([[order-refund-by-lines-gives-back]]).
- An order on a shared invoice, cancelled, credited and restored: nobody was told that its money is asked for nowhere (`erp/erp-restored-order.md`).
- ERP off, a return and a refund by lines priced the same unit in two ways: about one order in 25 given back by both kept a cent and stayed open ([[order-refund-lines-without-erp]]).
- A part return of an invoice in euros paid in yen asked for a part of a yen (`erp/erp-order-refund-currency.md`).

## What read clean? (confirmed 1, 2027-01-01)
- 480 orders refunded through iyzico, PayTR and PayPal (USD, EUR, JPY) by lines, sums and returns, cancelled and restored: answer lost, unreadable, refused, pending, less than asked (PayTR and PayPal, not through a return). The service's books and the order's agree each time.
- 260 orders with an issued invoice returned in parts: paper, refund, till and account agree to the minor unit.
- 300 exchange chains: money in is money out; a cent may stay after several exchanges of one line.
- 440 products kept for waiting orders beside purchase invoices, their cancel and return, stock counts, sending, cancel and restore: no unit lost, nobody waits while a unit is on sale.
- About 250 lives of several orders on one invoice against an invoice each, in USD, EUR and JPY.
- 380 sets with a part kept and returned later, with and without the ERP: refunds, papers, account and Tax Report end at 0.
- Makes and returns with the yen as base currency; refund and cancel e-mails in EUR and JPY.

## What was left?
- A second deposit after an unanswered one (`payment-without-answer-hunt.md`) is not held back, as a new cart is not; staff have the alert.
- Read only: a confirmed VAT number that stays when the billing page is taken away the same day. It needs that page removed under an open cart.
- iyzico's answer to a refund is booked with the sum asked for; its `price` is not read.
- Not tried: a real service, the delivery note, product feeds, an event's places and the booking widget on a page that asks the billing details, a product with a form or a proof, ad conversions, the referral reward, a renewal cut inside the order's writing, webhooks, MySQL.

Related: [[order-exchange-press]], [[order-refund-attempts]], [[order-returns-set-kept-amount]]
