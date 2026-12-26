---
name: decisions-made-product-354
description: Decisions made, product part 354 (2026-12-25, architect): a cancel's reason in a customer's letter, a form date not before another, delivery notes of an order sent in parts, tax paid at customs
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-353.md`.
- All of this part is the architect's, settled on a coordinator's question; none is an owner decision.

## Does a customer read the reason staff typed for a cancelled receipt? (architect, 2026-12-25)
- No. Before, the reason of a cancelled receipt or payment and of a bounced cheque stood in the opposite movement's description, which the reconciliation letter prints word for word.
- Every paper a customer or supplier reads makes that line from the movement's kind and its document ("Cancellation of receipt #12 dated …", "Cheque … bounced"), from one function, so older movements are right too. The reason stays in the panel, the API and the accountant's files.
- The field says the reason is for the books; a receipt's own description says the customer reads it.

## May a form's date be held not before another of its dates? (architect, 2026-12-25, #20432)
- Yes: a date field's rule "Not before this field", naming another date field of the form, with "The same day is allowed" on at first. Checked on the site and on a visitor's own edit; staff, the API and MCP stay free. Stored in `form_fields.rules`, no schema.
- The rule names a field by its id, so every copy of a form carries it over; a deleted field takes the rule off and the Form Field panel says so. It asks nothing while either field is hidden or empty. Two times of one day stay out.
- The six templates with a first and a last day carry it for new installs; a running site gets no data step. A shortest and longest stay is a wish.

## What does a delivery note list when an order leaves in parts? (architect, 2026-12-25)
- Before: always each line's ordered quantity, and one open note an address, so the paper with the first eight of ten said ten and the last two had none. That was how it was built, not a decision.
- A note filled from an order lists the address's units not yet on an open note: units refunded before sending off; the units that left where a shipped quantity is typed. A second note is allowed while such units remain.
- The sum on an address's open notes never passes ordered less refunded before sending. A cancelled note gives its units back. The documents card reads "8 of 10 on a note"; the invoice names all the order's notes.

## How is tax paid at customs entered? (architect, 2026-12-25, #20438)
- New Expense gets the tick "The whole amount is tax (paid at customs)": net 0, tax equal to the total, the rate still chosen, deductible by the category. No column: the tick is the only door to net 0 with tax, so it is read back from the figures.
- Not for customs duty, nor for tax declared on the return and never paid at the border. The tax report shows these on a line of their own under the rate. The API takes and answers `tax_only`. A line "tax only" on a purchase invoice is a wish.
