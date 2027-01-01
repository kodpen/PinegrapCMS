---
name: erp-named-tax-parts-typed
description: Which ERP documents typed by hand, copied or repeating name their taxes (GST + QST), which zone a typed line has, and when a line gets no names (rate changed by hand, second tax, purchase)
---

## Which typed documents get names?
- Every one is saved by `erp_invoice_draft_save()` (form, copy, API, repeat, quote, delivery note, hours, late fee), which writes the rows with the lines in one transaction (`erp_typed_tax_parts_save()`); saved again, they are written anew by the zone of that day. Issuing keeps them, and splits again only when it works out another tax for a line.
- The zone is the one the rate was offered from, `erp_account_tax_place()`: the account's, or the store's. `erp_account_zone_rate()` reads the same place.
- A line is named when its rate is what the zone's names come to, or the one it was offered: the zone's, or its product's own, split in the zone's proportions as on an order. Any other rate was typed by hand: no rows, and the whole document prints its one tax line.
- No rows either: a purchase (the supplier's taxes, not our zone's; so a bill read from the e-document inbox too), a line with a second tax, a line without tax. A withheld line is named for its whole tax.
- A quote and a purchase order keep their lines in `line_data`, outside the table: they name nothing; the invoice made from a quote does.

## Why not "Other tax" beside the names for a rate typed by hand?
- Architect (2027-01-01): a rate that was changed by hand and is not the sum of the zone's names gets no rows, and the document shows one tax as before. The named lines of such a document keep their rows: the API's lines and the tax report by name read them line by line.

Tests: `tests/erp_typed_document_taxes_test.php`.

Related: docs/memory/erp/erp-named-tax-parts.md, docs/memory/erp/erp-tax-names-zones-and-second-tax.md, docs/memory/erp/erp-vat-report-by-name.md
