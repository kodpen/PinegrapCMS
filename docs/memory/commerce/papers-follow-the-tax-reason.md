---
name: papers-follow-the-tax-reason
description: What an order's papers read from order_items.tax_reason: India's Bill of Supply and Invoice-cum-Bill of Supply, and the line "No tax: delivered to"
module: vat_checkout, country_words
---

## What do an order's papers read from a line's tax reason?
- The title of a seller in India's invoice follows it: "Bill of Supply" when every line is exempt or nil-rated, "Invoice-cum-Bill of Supply" when taxed and exempt lines stand together for a buyer without a GSTIN.
- The line "No tax: delivered to" is shown for the lines whose reason is `no_zone`; an order without reasons is decided as before.
