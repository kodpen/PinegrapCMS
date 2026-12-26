---
name: removal-firm-hunt
description: Bug hunt of a removal firm (2026-12-25, #20537), from the price request to the signed quote, the hired boxes and an office move billed in three parts: what was fixed, clean, left
---

## Which story was walked?
- An Irish sandbox shop (euro, pound, VAT 23%) on the Home Services template: a price request with a photo; a quote by hour, cubic metre and fixed price with boxes for sale and for hire, changed once and signed on its link; the invoice moved to the customer's employer, paid in cash and by card.
- A box deposit taken, two boxes missing, the rest paid back; a move abroad quoted and billed in pounds; an office move billed in three invoices; a customer whose address changed after the move.

## What was fixed?
- Edit Sales Quote offered a firm's name as "Name of the person signing", and it was sealed with the signature: `erp/erp-quote-panel-sign-lock.md`.
- A draft invoice printed the address of its last save although the account had moved: `erp/erp-manual-invoice-form-and-snapshot.md`.

## What read clean?
- Tried: a quote changed after it was opened is not signed from the old page; a signed quote cancelled and opened again takes no second signature on its link; the employer's 30-day term on the moved draft; a receipt in another currency than the invoice is refused; the deposit account closes at 0.00.
- Tried: three part invoices, where the quote names what is not billed yet; aging, account list, statement, dashboard and VAT report agree.
- Tried: an issued invoice keeps the old address after the customer moved; one issued later takes the new one.
- Read: the quote's status moves, save, invoice, search, expiry and mail (`includes/erp/quotes.php`); marketing consent is asked when a flow's e-mail box runs, and a form without an opt-in box is no answer.

## What was left?
- #20549: the linked contact's postal address changes and the ERP account keeps the old one, untold (only the e-mail address is told).
- One quote makes one invoice; the other parts are typed by hand. A quote has no reason it was lost, and the list has no won and lost totals.
- No profit by lorry, and nothing keeps one lorry off two moves of a day (`plans/booking-resources.md`).
- A price reduction without goods (the scratched wardrobe) has no document of its own (`made-to-measure-furniture-hunt.md`).
- An ERP invoice starts no Workspace flow that knows the customer, so the review request a week later hangs on an order, a form or a booking.

## What was not walked?
- The survey visit as a booking, the lorry and crew in Workspace, the date moved twice, the move cancelled two days before, a flow really sending the review e-mail.

Tests: tests/erp_quote_signer_name_test.php, tests/erp_draft_live_account_test.php. Related: docs/memory/erp/erp-quotes-hunt.md, docs/memory/commerce/made-to-measure-furniture-hunt.md
