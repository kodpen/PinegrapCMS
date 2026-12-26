---
name: erp-zero-price-asked
description: Issuing an ERP invoice with a line that comes to 0.00 is refused until the person says yes: which lines, form, repeat, API (confirm_zero_price), what is not asked
---

## What happens when an invoice with a line at 0.00 is issued?
- Architect (2026-12-25): the lines are named and the person is asked once; no column tells an empty price from a typed 0. An empty price box is stored as 0, so a product picked for an invoice in another currency was issued at 0.00, read Paid and took its goods out of stock.
- The server refuses: `erp_invoice_issue($id, $by, $zero_price_ok = false)` answers `zero_price => true` with the sentence of `erp_zero_price_refusal()` (`includes/erp/zero_price.php`), before a number is taken. `erp_invoice_create_manual()` takes `zero_price_ok` in its data.
- The sentence names five lines by their product, without a number (the form's empty rows are not counted, so a number would not be the row on the screen), and counts the rest. In a document that is not in the home currency, a line whose product has a list price (a purchase: a last cost) says which currency that price is in.
- Asked by the stored `line_total` (before discount), not the unit price: 0.01 x 0.1 is asked about too; a line a 100 % discount takes whole is not. A draft may be saved and shown at 0.00.

## How does the form ask?
- New Invoice and the draft screen: the refused issue comes back with the error and a box `zero_price_ok` beside the button (`erp_zero_price_ask()`), so a yes works without JavaScript. `assets/js/erp_zero_price.js` hides the box and opens the panel's dialog: "Issue It Like This" ticks it and presses "Issue the Invoice" again, "Go Back" leaves the form. Nothing remembers a yes, so the next press asks again.
- Trap: the panel holds the first submit of every form back to refresh its token and sends it a moment later. A mark taken away in a `setTimeout(…, 0)` after the press never arrives; it stays until the form is edited.

## Is a repeating invoice asked?
- When "Repeat this invoice" is pressed with "Issued straight away" (`erp_invoice_recurrence_create()`, `zero_price_ok`). With drafts the person who issues each one is asked.
- A run always passes the yes (`erp_invoice_recurring_make()`), so a repeat started before the question existed does not begin to fail. The yes is kept in `form_data`; without it the run writes "Issued with lines at 0.00: …" to `last_error`, which the invoice's card and Repeating invoices show.

## What do the API and the connector send?
- `confirm_zero_price: true` on `POST /erp/invoices/{id}/issue` and `POST /erp/invoices/{id}/recurrence` (mode `issue`); without it 409 `zero_price`, as the other calls that need a yes, in a dry run too.

## What is not asked?
- An order's invoice and a return: they write their own lines (`order_bridge.php`, `returns.php`), so a set's parts, a gift and an order with a full discount go on as before.
- A draft made from a quote, a delivery note, a purchase order or an inbox document is issued by a person, so it is asked.

Tests: `tests/erp_zero_price_asked_test.php`.

Related: docs/memory/erp/erp-zero-invoice-paid.md, docs/memory/erp/erp-document-start-currency.md, docs/memory/erp/erp-manual-invoice-draft-issue.md
