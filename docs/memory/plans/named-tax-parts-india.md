---
name: named-tax-parts-india
description: NT7 of plans/named-tax-parts.md, India: the paper's title follows the reason for a zero tax (Bill of Supply, an export's invoice, Invoice-cum-Bill of Supply)
---

## Which title does a paper carry for a seller in India?
- A registered seller of exempt goods issues a bill of supply, not a tax invoice (CGST Act, s. 31(3)(c)); an export is zero-rated and keeps the tax invoice. Zero tax alone does not tell the two apart, so the title follows the reason for the zero.
- Every line exempt or nil-rated: "Bill of Supply".
- An export: the invoice, with the line the order already shows for a delivery outside the tax area (`commerce/no-tax-outside-the-tax-area.md`).
- Taxed and exempt lines together for a buyer without a GSTIN: "Invoice-cum-Bill of Supply" (CGST Rules, rule 46A).
- An order sold as Tax-Exempt keeps the invoice's title: a bill of supply is for exempt goods, not for a buyer who pays no tax (architect, 2026-12-26).
- The reason is read from `order_items.tax_reason` (owner, 2026-12-26, poll 545; `workflow/decisions-made-schema-122.md`). A stored order from before the column cannot tell it and keeps the invoice's title.

## What is left out?
- A seller under the composition scheme, who issues a bill of supply for everything.

Related: docs/memory/plans/named-tax-parts.md
