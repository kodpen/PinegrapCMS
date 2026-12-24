---
name: refund-money-off-other-invoice
description: "A confirmed refund takes its money off the other ERP invoice it paid: what is lowered, a closed period, the note on the invoice and the account when nobody was asked, the API field (#19909)"
module: refund_money_elsewhere
---

## What happens to the other invoice when a refund is confirmed?
- Architect (2026-12-24): the second yes takes the money off it as well, the choice already set: "Take 40.00 USD off INV-7 and refund". The invoice asks for the 40.00 again; before, it stayed Paid with money that had left the shop.
- Only the part of the refund that stands there is taken, the newest allocation first, in the receipt's currency.

## And when nobody could be asked?
- A refund the payment service reports by itself and a customer's own cancel undo nothing: the other invoice and its account carry a note with the same button. It is worked out when the screen is read, so an old case shows it too.

Related: refund-money-used-elsewhere.md, docs/memory/erp/erp-free-over-allocated.md, docs/memory/erp/erp-fx-difference-date.md
