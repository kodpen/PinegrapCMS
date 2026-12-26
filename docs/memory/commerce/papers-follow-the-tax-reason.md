---
name: papers-follow-the-tax-reason
description: "What an order's papers read from order_items.tax_reason: India's Bill of Supply and Invoice-cum-Bill of Supply, where the title stands, and the line 'No tax: delivered to' (#21465)"
module: order_tax_reason, vat_checkout
---

## Who reads the reason?
- `pg_orders_tax_reason_lines($order_ids)` (`includes/fn/order_tax_reason.php`) alone reads it back: one query for one order or a list, with the line's place, its product's tax fields and whether it was collected at the shop. A new reader takes its rows, never a query of its own.
- Its readers: `pg_vat_order_outside_countries()` (the line) and `erp_india_invoice_titles()` (the title). A code is compared only inside that module (`pg_order_tax_reason_is_goods()`, `pg_order_tax_reason_countries()`).

## Which title does an invoice made from an order carry for a seller in India?
- Every line `goods_exempt` or `goods_zero`: "BILL OF SUPPLY" (CGST Act, s. 31(3)(c)).
- Such lines beside taxed ones, for a buyer without a GSTIN: "INVOICE-CUM-BILL OF SUPPLY" (CGST Rules, rule 46A). A tax charged on the shipping counts as a taxed line. A GSTIN is 15 characters that begin with two digits; a PAN is none.
- Everything else keeps the title of `invoice-title-by-country.md`: a buyer with a GSTIN, any line that leaves India (an export is zero-rated whatever the goods are), any line `no_zone` or `zone_zero`, a line without a reason and without tax (an older order), a seller without a tax number.
- An order sold as Tax-Exempt keeps it too, even when all its goods are exempt: a bill of supply is for exempt goods, not for a buyer who pays no tax (architect, 2026-12-26).
- Exempt goods collected at the shop or sold at its counter stay in India, whatever the buyer's address.
- The rules are read from the texts named here and in `invoice-title-by-country.md`; no accountant has read the result.

## Where does the title stand?
- On the document (`erp_invoice_document_data()`): the panel's PDF, My Account, the public link, the mail's attachment, the archive. A PDF kept before stays as it was issued.
- In the mail with it: the subject, the heading, the row with the number, the covering text of a bill of supply (a text the store saved itself stays); and the kind of a row of the My Invoices widget.
- Not on the receipt, the order summary and the printed order: they are no invoices and carry no such title in any country. A return keeps "CREDIT NOTE" or "RETURN INVOICE".
- The seller's country is asked before any query: for a seller elsewhere the papers are the same to the last byte.

## What decides the line "No tax: delivered to …"?
- With a reason on any line, the reasons alone: the foreign countries of the `no_zone` lines that cost something and were not collected at the shop. A zone or a product changed later moves nothing. In a mixed order the other reasons are not named.
- Without one, the zones of today, as before (`no-tax-outside-the-tax-area.md`).

## What is left out?
- A seller under the composition scheme, who issues a bill of supply for everything.

Tests: `tests/papers_tax_reason_test.php`, `tests/erp_india_papers_test.php`.

Related: docs/memory/commerce/order-line-tax-reason.md, docs/memory/commerce/invoice-india-papers.md, docs/memory/commerce/no-tax-outside-the-tax-area.md
