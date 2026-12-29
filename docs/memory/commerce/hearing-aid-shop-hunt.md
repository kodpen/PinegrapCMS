---
name: hearing-aid-shop-hunt
description: Bug hunt of a hearing aid and orthopaedic shop (2026-12-29, #23365): trial deposit, insurer, insoles with a proof, battery subscription, loan device; one fault, what read clean
---

## Which way was walked?
- The Pharmacy template on a new German site (EUR, 19%, 7% and exempt goods, prices that include tax), panel in English, the ERP on, at 1440 and 390 px, as the shop, its staff member, two customers and an accountant without other rights.
- The renewals ran the job's own code with a moved clock and a stand-in for the card service.

## What was fixed?
- A product picked on a quote or a sales invoice, and the draft made from a delivery note, took the shop's price with its tax as the price before tax: 1,290.00 came to 1,380.30. Fixed in a PR of its own: `erp/erp-line-price-follows-shop.md`.

## What read clean?
- Trial: a held deposit is named on the account, its statement and the reminder; one side brought back and exchanged for another model gives stock, return invoice, new invoice and closing balance that agree; the deposit set against the new invoice, another given back in cash from its till.
- Two payers, two invoices: each reminder goes to its own account, the insurer's names the 20.00 it paid short; a gift card counts as paid on the order's invoice.
- One order with 7%, 19% and exempt lines: invoice, PDF, VAT report, the accountant's screen and the pack of the month give the same sums.
- Insoles with measures, a photo and a proof: an answer changed after the approval offers a new version; a withdrawal of the whole order leaves the insoles out and takes the shoes, the refund and the return invoice with them.
- A daughter pays: receipts and the invoice name her, the parcel her mother; the invoice opens an account of her own though the e-mail is her mother's.
- Batteries: two packs instead of one from the next charge, one delivery skipped, a renewal with an empty stock, tax and invoice of the renewal order.
- Repair: a delivery note for the loan device, an invoice of 0 within the warranty (asked before it is issued) and one with labour after it.
- Home visit: the day's list at 390 px shows a staff member their own visits with the address from the notes, and nobody else's.

## What is so by design?
- No field for a serial number (the line's description or the notes hold it), no loan or rental record: a delivery note moves no stock. No address on a booking, no quote made from it, no invoice split between accounts, no gift card on a booking's deposit.
- A unit price is kept to the hundredth without tax: 45.00 with 19% is invoiced at 45.01 on a line typed in the ERP.
- Customers are counted by e-mail address, so two people who share one are one.
- The renewal's delivery address and a change of the paying card have hunts of their own (`subscriptions-address-hunt.md`, `subscriber-card-expires-hunt.md`).

## What was left?
- Not walked: a repair's ticket (`erp/repair-counter-to-warranty-hunt.md` walked it), and the answers of a subscription (held by other work).

Related: docs/memory/commerce/optician-hunt.md, docs/memory/erp/erp-held-deposit.md
