---
name: anniversary-prize-draw-hunt
description: Bug hunt of a toy shop's anniversary week (2026-12-25, #20733): a prize draw by form, a one-use code for every entrant, a gift over a sum that runs out, the lists, the report; fixed, read clean, left
module: order_offer_code
---

## Which story was walked?
- A sandbox with its clock moved, the site in Berlin, the server in UTC, the week of 22 to 28 March 2027 with the clock change on its last day. A classic form with a quiz question that grants an offer (15%, 30 days), 3,000 entries, a gift with orders over 1,000, a second order discount; classic cart and checkout.

## What was fixed?
- Once the gift had run out no order over 1,000 could be placed: `offer-gift-out-of-stock.md`.
- An order used up the customer's one-use code though another offer took more off, or the code's conditions were not met; View Order named that code beside the other offer's discount: `offer-use-at-submit.md`.
- A code used by another order meanwhile left the cart without a word: the same file.
- The form mailed codes of an offer that was over or switched off: `designer/custom-form-quiz-gives.md`.
- Tests: `tests/offer_code_gift_test.php`.

## What read clean (tried)?
- Entries: the same address in capitals, a double tap (stored once), a wrong answer, a fourth entry of one address in a day (stored, no mail and no code), the newsletter tick on the contact only when given. The mail carries the code; `/de/` and `/tr/` pages refuse in their own language.
- The code in small letters, by a link (`?o=`), typed by a second person, sent by two carts, on a page left open.
- 3,009 entries: list, right answers as a filter, export (2,255 rows, times in CET and CEST), the Summary tab; 3,000 key codes: list and export.
- Order Reports by offer against the database: orders, discount and total agree. An ad's campaign is on the visit and on the order.
- An entrant erased in the Privacy centre: asked which person of the address is meant; the entry and its contact go, the key code and the order stay.
- The gift with shipping on, one recipient and several.

## What was left?
- A cancelled order leaves the one-use code used, and the order does not name it: #20753 (needs a decision).

## What does Pinegrap not have for such a week?
- A form that closes at a time by itself on a classic page (designed pages have a schedule), one entry per address, a countdown, a pop-up with dates.
- The code's last day in the form's e-mail; a list filter for an answer left empty; a retention period for forms under a year; a draw.

## What was not walked?
- The pop-up, the header bar and the QR code; a designed page taken off at the end; the photo upload; the draw from a Workspace table; winners' mails and prize orders; a return that falls under the gift's sum; margin; a payment service.

Related: docs/memory/designer/photo-contest-hunt.md, docs/memory/commerce/one-day-sale-hunt.md, docs/memory/commerce/offer-codes-hunt.md
