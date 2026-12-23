---
name: lead-to-sale-hunt
description: Bug hunt of a lead from the first message to the sale (2026-12-23): the deal in a Sales pipeline table, its sales quote changed, signed and invoiced; five faults fixed, what read clean, what was left
---

## Which way was walked?
- A deal of a contact in a Sales pipeline table (`workspace/workflow-table-starters.md`), a second one beside it, the contact's channel, a sales quote changed several times, sent as a guest link, signed, opened again, accepted at another total, invoiced, the invoice cancelled, the quote rejected and accepted again. Played on a sandbox by three people.

## What was fixed?
- The follow-up task of a quote about to run out stayed on the old day when the date was moved, and stayed open once the quote was decided (`erp-quote-followup-settle.md`).
- The guest link thanked the customer for a quote changed after they signed it, and the list and the heading marked it "Signed": now "Changed after it was signed" (`erp_quote_signed_mark()`).
- Two people editing one quote: the second save wrote over the first. The form posts the hash of the quote it was opened on (`d`); `erp_quote_save(…, $shown_hash)` refuses once and keeps what was typed, the next save replaces. A caller without a hash (API, change card) saves as before.
- The customer history named a deal without its stage (`workspace/workspace-customer-history.md`).
- The Board and the grid showed a deal's contact as "contact #1" (`workspace/workflow-tables-pickers.md`).

## What was seen clean?
- The guest link refuses a quote changed since the page was opened; a quote becomes one invoice; a cancelled invoice gives the quote back; the customer card's balance and open quotes; the grid's totals.

## What was left?
- Changing a deal's owner tells nobody, and a table row keeps no history of its stages: both are features, not built.
- A quote's draft invoice editor has no check for two editors.

Related: docs/memory/erp/erp-quotes.md, docs/memory/workspace/workflow-tables-overview.md
