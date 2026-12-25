---
name: erp-kept-pdf-replaced
description: When the kept PDF of an issued ERP invoice is replaced (Move to today, the buyer repair form) and why it never is while the object store does not answer (PR #17596)
---

## When is a kept PDF replaced, and when never?
- Only where the printed content was corrected before the invoice went to the provider: Move to today and the repair form (`erp_edoc_invoice_party_fix()`) call `erp_archive_replace_invoice()`, which lets go of every kept row (an older one left behind came back with the old date) and defers a new render.
- A delivery note's is drawn again when its address gets a second note or loses one ("Part 1 of the order", `erp-waybill-in-parts.md`).
- Never while its copy is in the object store and cannot be fetched: `erp_archive_store()` then keeps nothing for an invoice or delivery note (`erp_archive_copy_away()`), and callers draw it for that request alone. Today's template and address used to take its place for good.
- The public address (`erp_invoice.php`) also draws it for the request where no copy can be kept. Test: `tests/erp_document_archive_test.php`.
- Otherwise it stays as issued, empty boxes in place of letters the font lacks included; one Site Log line says so when it is kept (docs/memory/core/pdf-letters-not-drawn.md, PR #20290).

Related: docs/memory/erp/erp-document-archive.md, docs/memory/erp/erp-edoc-send-readiness.md
