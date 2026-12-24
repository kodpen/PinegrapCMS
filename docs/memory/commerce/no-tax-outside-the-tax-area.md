---
name: no-tax-outside-the-tax-area
description: The line "No tax: delivered to {country}, outside the shop's tax area." on an order: when it shows, where, and why an old order may stay silent (#19882)
module: vat_checkout
---

## When does an order say that it was sent outside the tax area?
- When tax is on, the order is neither exempt nor under the reverse charge, and a taxable line is at 0 because its address is in no tax zone of the shop and not in the shop's own country.
