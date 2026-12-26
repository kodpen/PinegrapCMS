---
name: erp-on-behalf-paper
description: How the printed invoice and quote (PDF, e-mail) show the lines marked "Paid on the customer's behalf" (on_behalf): a group of their own with its subtotal, the total unchanged
---

## How does the paper show a marked line?
- The invoice's and the quote's document, their PDF and their e-mail put the lines marked `on_behalf` together under the label "Paid on the customer's behalf", with a subtotal of their own (#20583). The document's total does not change.
- A document without a marked line is byte for byte what it was. E-documents (UBL) are not touched.
