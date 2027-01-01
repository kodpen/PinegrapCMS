---
name: balances-random-steps-hunt
description: Bug hunt (2027-01-01, #24336) of gift cards, store credit and reward points after random steps through every door that moves them: how the run is built again, what was fixed, read clean and left
module: store_credit, store_credit_points, store_credit_refunds, order_under_payment
---

## Does a card's balance, a person's points and an order's total add up after any order of steps?
- Yes, but for the two faults below. About 5,000 steps in some 75 walks with a fixed seed, held against an own count after every step, and 466 rounds of two to four requests at once on one card, one person or one order.

## What was fixed? (not in 2026.4.10)
- An order whose payment got no answer, found paid when its buyer sent a form on the website again, stood complete without its points, receipt, stock, rights and mails, and the buyer read "An unexpected error occurred": `order-under-payment.md`.

## What was left?
- #24342, needs a decision: the money a customer pays for what the gift cards left short (`gift-card-short-awaiting-payment.md`) is kept nowhere once it is recorded, so no cancel and no return gives it back.

## Which doors were mixed?
- Storefront API: cart, confirm by transfer, by card, with nothing due, pressed twice, declined, an answer that is lost and comes later. The website's Express Order: codes of several cards, gift cards sold, pressed twice. The counter's `POST /orders`.
- Payment recorded, recorded twice, taken back; cancel and restore, twice too; a cancelled order's refund as store credit or by hand; a refund through the service by lines or amount, refused too; a return given back as credit, by hand or through the service.
- Points converted in two windows; a balance changed over the API; credit issued, voided, ended by the job; an account deleted with credit open.
- Orders in euros, yen and lira; points at 3 a unit with a smallest conversion; a bonus of 12.5 %; a card surcharge; the ERP on with automatic invoices and receipts.

## What holds after every step?
- A card: balance = amount less what placed orders took, less what was voided, ended or taken back with points. Redemptions and the audit trail together tell the same balance.
- Points: what the units still held give, less what was converted; a take-back goes to the points cards only for points that are gone.
- An order: total + gift card discount stays; cards gave + still short = asked; refund rows = refunded amount; a cancelled order that owes money says so, one that owes none does not.
- A card of a refund = the refund + the bonus on its payment part, at the order's own rate.
- The same totals, refund and amount due in `GET /orders/{id}` and the customer's own order; the same credit in `GET /customers/{id}/credit`.

## What looks wrong in such a run and is not?
- "Take Back Payment Received" with an automatic receipt standing, then a cancel: the order owes the money, the books say that it came in.
- A counter sale with the ERP on and no till named: no receipt, so its cancel owes nothing.
- A restore gives fewer points than the goods: the rest had been spent as credit (`order-cancel-points.md`).

## How is the run built again?
- PHP beside the site, the built-in server with `PHP_CLI_SERVER_WORKERS=10`; a new person for each seed; the API with an application of all scopes and `X-Forwarded-Proto: https`; the pages' own forms.
- Stripe is a stand-in on port 443 of the site's closed network: its name in `/etc/netns/<network>/hosts`, its own certificate in `curl.cainfo`, the name in the `no_proxy` line of `data/config.php`. The card's token says what happens: paid, declined, paid and silent until told.

## What was not tried?
- A refund by the lines of an ERP invoice, a move to another base currency, Givex, an exchange order, a person merged, an erasure, MySQL, a real payment service, the screens at 390 px (no screen was changed).

Tests: `tests/order_under_payment_test.php`.

Related: docs/memory/commerce/gift-card-store-credit-hunt.md, docs/memory/commerce/store-money-returns-hunt.md, docs/memory/commerce/taken-back-sale-person-hunt.md, docs/memory/commerce/stock-random-steps-hunt.md
