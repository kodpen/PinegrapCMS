---
name: kitchen-made-to-order-hunt
description: Bug hunt (2026-12-24, #20195) of a kitchen made to order, from the enquiry and the visit to the quote, the first payment, the delivery in two parts and the last payment: fixed, clean, left
---

## Which story was walked?
- A carpenter's site in German with euro, the ERP on: an enquiry form with a photo, a visit booked by staff, a sales quote with its own lines (5.45 m, 7.245 m²), changed and signed by its guest link on a phone, 40 % paid first, an extra line after the approval, a delivery note, the rest by bank transfer 3 cents short, a free door, a supplier's invoice.
- The quote and its invoice again in yen.
- Read in the code only: the customer's approval of a drawing. Not walked: the eight weeks of tasks (`workspace/customer-project-story-hunt.md`) and the installation day in the calendar.

## What was fixed?
- The invoice's e-mail asked for the whole sum while the account held the deposit (`erp-held-money-named.md`).
- A delivery note from a typed invoice, or with an empty recipient, left the postcode out of the delivery address. It stands behind the street, as on an order's note (`erp_waybill_account_address()`): the note has no field for it.
- The quote's guest page wrote its days in the panel's form (31/1/2027) beside an e-mail and a PDF that say 31.1.2027: `erp_quote_page_date()`.
- "Create guest link" gave an address without the account's Document language, though the e-mail's link has it: both ask `erp_quote_link_for_account()`.
- The reconciliation letter's "Generated at" was in the panel's date form, the rest of the letter in the account's language.
- An invoice without a discount showed "−€0,00" on Edit Invoice.
- The first e-mail with a guest link said that an earlier link no longer works.

## What read clean?
- The sum is the same on the quote, guest page, PDF, invoice, receipt, statement, VAT report and Profit and loss, in euro and in yen.
- A down payment invoiced by mistake: allocation removed, invoice cancelled, the money is free on the account and the next invoice names it.
- "Close the remainder" brings the statement to 0.00; the free door is an invoice of 0.
- The guarantee stands in the quote's notes, which go to the invoice and its PDF.

## What was left?
- No down payment invoice: a line below zero is refused on a typed invoice, so the first payment is a receipt on account.
- An invoice without an order takes one delivery note; the second part of a delivery is a note of its own without the invoice.
- After signing, the guest link shows the thanks alone, not what was signed.
- An outside approver reads the request's words, not the file named in it.
- An ERP invoice has no job or project, so a job's income and cost are read through the account and the lines' words.

Tests: `tests/erp_kitchen_to_order_test.php`.

Related: docs/memory/erp/erp-quotes.md, docs/memory/erp/erp-open-deposit-note.md, docs/memory/erp/erp-close-remainder.md
