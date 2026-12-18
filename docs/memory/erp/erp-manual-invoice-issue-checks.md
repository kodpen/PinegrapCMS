---
name: erp-manual-invoice-issue-checks
description: What issuing a typed ERP invoice draft checks again: the e-document buyer on the account card (not the draft's copy), a delivery note's account and side, the enabled currency.
---

## Which buyer does the e-document check at issue judge?
- The account card as it is now. `erp_invoice_issue()` and the API's issue rehearsal (`erp_api_invoices_issue()`) pass the draft through `erp_invoice_issue_party_row()`, which empties the `account_*` copy the draft was saved with, so `erp_edoc_invoice_party()` reads the card.
- Why: the issue copies the card onto the document (`erp_invoice_snapshot_account()`). Before PR #13671 the check read the draft's old copy: a card completed after the draft was saved was still refused ("Fill the card in and issue it again") on every API issue until the draft was saved again, and a card emptied since passed and reached the provider without the fields. The panel's draft screen saves before it issues, so it met this less.

## What may a draft opened from a delivery note not change?
- Its account (`erp_waybill_account_refusal()`) and its side: it stays a sales invoice (`erp_invoice_waybill_direction_refusal()`), asked on every save and again at issue.
- Why: a delivery note is written only for a sale. The draft screen's Direction box let it become a purchase bill, which credited the customer for the goods the note sent out and moved them into stock (fixed in PR #13671).

## What may a draft made from a purchase order or a late fee not change?
- Its side: a draft with `purchase_order_id` stays a purchase invoice, one with `late_fee_through` a sales invoice (`erp_invoice_source_direction_refusal()`), asked on every save of the stored draft, again at issue and in the API's issue rehearsal (PR #16167).
- Why: the Direction box let a purchase order's draft become a sale, which charged the supplier and took the goods out of stock while the order never counted them received; a late fee draft as a purchase owed the customer the fee.

## Which currency may a draft be issued in?
- Only one the ERP still works in (`erp_fx_currency_allowed()`), as the save asks: a draft saved in a currency taken off the list since is refused with "That currency is not enabled for the ERP." before a number is taken (PR #13671).
- The editor of a draft, quote or purchase order keeps the stored code in the Currency list, marked "not enabled for the ERP" (`erp_invoice_form_keep_currency()`); with foreign currencies off the save keeps the stored code (`erp_invoice_form_currency()`). Before, the box fell to the home currency and a plain save rewrote 100 EUR as 100 TRY; now that save is refused.

## Where is the second tax limit?
- A sale only: `erp-tax-names-zones-and-second-tax.md`.

Related: docs/memory/erp/erp-manual-invoice-draft-issue.md
