---
name: company-gifts-hunt
description: Bug hunt of a company's New Year gifts (2026-12-24): thirty recipients in one order, packed over days, one back, one broken, two cancelled, ordered again; what was fixed, clean, left
---

## What does a shop offer a company that sends gifts to many people?
- One order holds any number of recipients: each line of the cart names its "Ship to", and each recipient has an own address, arrival date, shipping method and shipping charge.
- The card's text is a custom field of the shipping address page or a field of the product's form; both stand on the packing slip (`gift-for-another-hunt.md`).
- A signed-in buyer's recipients are kept in the address book by their "Ship to" name, and Reorder brings each line back under that name (`order-history-reorder.md`).
- The buyer's PO Number is a field of the billing step and stays on the order.
- There is no file upload for a list of recipients: each is added in the cart.

Related: docs/memory/commerce/order-several-addresses-hunt.md, docs/memory/commerce/company-buys-hunt.md
