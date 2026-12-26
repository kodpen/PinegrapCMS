---
name: erp-hours-list
description: "List of hours" of an ERP invoice made from Workspace time (includes/erp/hours_list.php): what it holds, how it agrees with the invoice, when it is drawn for good, where it goes, who may make it
---

## What is it?
- A PDF beside an invoice drafted from a channel's hours (#21226): day, what was done (the entry's note, "Time spent" without one), duration, and on staff's choice the people's names and the rates with amounts. Before it an office typed the list by hand.
- Card "List of hours" on Draft Invoice (saved with the draft) and on the issued invoice (Attach the list, Replace the list, Take the list off, Preview). An invoice whose lines name no task has no card.
- Template `includes/erp/templates/hours_list.html`; the `<style>` of a shop's own invoice template is laid over it. It has no settings card of its own.

## How does it agree with the invoice to the cent?
- `erp_hours_list_rows()` never works an amount out anew: a line's stored `line_total` is shared among its entries with `erp_allocate()`, in the currency's own step. A row can be a cent off its hours times rate, as the line is (twenty minutes and four hours at 240.00 are 1,039.99).
- Hours cut or added on the line stand as a row "Difference", a line's discount as "Discount"; then the other lines, the tax and the invoice's total.
- Refused in words: no line names a task; hours whose tie was undone; rates asked for while a line's unit is no longer the hour. Time whose line was taken off is not listed.
- The rate column is the line's exact price (`erp_price_exact()`, `erp-fine-unit-price-model.md`), so 1.0045 is printed as it is.

## When is it drawn for good?
- On a draft the choice is kept with a first drawing: a `files` row, `erp_doc_type` `hours`, the choice in `files.description` ("names rates draft"). No column was added.
- At the issue `erp_hours_list_seal()` draws it from the invoice as issued, before the automatic e-mail; from then on no change of the hours reaches it. One that agrees no more is let go of, with a warning and a log line.
- A list replaced or taken off an issued invoice stays on file as `hours_old` and goes nowhere; a draft's is deleted, also with the draft.

## Where does it go?
- A second attachment of the invoice's e-mail, sent by hand or on its own (`erp_hours_list_file()`).
- `get_account_document.php?id=…&hours=1`, linked on My Invoices beside the PDF (`_pg_acct_invoices_hours_link()` adds the link to a saved design; token `__invoice_hours_url`).
- The panel: `get_erp_invoice_pdf.php?id=…&hours=1`. Not in the API, the accountant pack or the file manager's ERP folders.

## Who may make and open it?
- An ERP user who may write and who reads the channel the hours were written in (`erp_hours_list_may_read()`): the ERP right alone opens no private channel, so another ERP user sees only that a list goes with the invoice.
- Its words are the customer's, so every one is an existing key of all language packs (test). "Hours" is not used: the packs have it as opening hours.

Tests: `tests/erp_hours_list_test.php`.
