---
name: payment-unanswered-mark
description: A charge of a gateway that cannot be asked about it (the six old ones, classic Stripe, PayPal Express) marks the order until it is answered or staff have checked
module: payment_unanswered, payment_unanswered_panel
---

## What is the mark?
- `orders.transaction_id` of an incomplete order holds `unanswered-<way>-<unix time>`, Express with its token before the time. `submit_order.php` writes it once, before the ways part and before the charge leaves (`pg_payment_unanswered_begin()`), with a conditional update: an order changed meanwhile starts no charge.
- Before PR #23943 (2026.4.10 too): a charge whose answer was lost left nothing on the order, "Please try again" was shown, and the second try took the money again.

## When does it go?
- Taken: the completion writes the gateway's own id over it. A payment that names no id leaves the field empty; no placed order keeps a mark.
- Refused by the service: off, the stock hold is released. Every code that can be read is a refusal, except those of `pg_payment_unanswered_unclear_codes()` (one line each with its meaning). Known limit: an unclear code not listed counts as a refusal; the list was not checked against the providers' documents.
- Paid without a transaction number (null or blank; "0" is a number) at Payflow Pro, Payments Pro or PayPal Express: held as no answer (`pg_payment_unanswered_taken()`, after the ways). Their bodies only look for an error, so a proxy's error page passed for a payment (2026.4.10 too). The others name their success.
- The request never left the server (name not resolved, not connected, `request_size` 0): off, today's error. A timeout is no such case.
- Anything else: the mark and the stock hold stay (the hold runs out by itself), the buyer reads "Please do not pay again before the store has checked it.", staff get the `payment_notice` alert. The service's words go to the Site Log and the alert, never to the buyer; no other part of the answer is logged.
- A request that died after the charge left told nobody, so the next try that meets the mark raises the same alert (once a day an order).

## What can the buyer do meanwhile?
- That cart takes no new payment, by any method; a PayPal Express return opened again stops at its start with the same sentence. The visit that paid keeps the cart; another visit lets go of it and starts a new one.
- Signed in to the order's account elsewhere, the buyer reads that sentence too, five minutes after the charge was sent. Anybody else, with the cart's cookie or its link, reads that the store is checking a payment made for the cart and to ask it before ordering again if they paid (architect, 2026-12-31: never who, how much or how). Within the five minutes both read that the payment is open.
- No abandoned-cart reminder goes out for it (`pg_abandoned_order_lines_sql()`).

## Who takes it off by hand?
- View Order shows a note with "I Checked: Allow Payment" to whoever may open the order. It asks to look on the gateway's screen and give taken money back first. It takes off only the mark the page showed, not while a payment runs, and the Site Log names who did it. No button completes the order.
- Deleting such an order warns and alerts, as for any payment nobody can ask about (`payment-asked-before-close.md`).

## Where is it not shown?
- `pg_payment_unanswered_shown()` empties it wherever a transaction number is printed: View Order, its print, the export, the API, the buyer's order page and invoice. A new screen that prints `transaction_id` calls it.

## What of the six frozen gateways?
- Two lines each in `submit_order.php`: `pg_payment_unanswered_no_answer()` where no answer came, `pg_payment_unanswered_refused()` before the error is told. Nothing else changes (`payment-driver-layer-decisions.md`).
- Payflow Pro over COM or `pfpro` has no cURL number: no answer there always counts as unclear.
- Recurring profiles asked for after the order is placed are outside the mark.

Tests: `tests/payment_unanswered_charge_test.php`. Related: commerce/payment-lost-answers.md, commerce/payment-unclear-alert.md, commerce/stock-holds.md
