---
name: on-account-order-ships
description: An unpaid order placed on the ERP account (orders.erp_on_account 1) is prepared at once like cash on delivery: To ship, the waves and Pack take it, its state stays Payment pending
module: order_list, pick_waves, pack
---

## Is an unpaid order on the ERP account prepared before it is paid?
- Yes. It enters To ship, the pick waves and Pack at once; its payment state stays "Payment pending" and its books stay unpaid until the receipt is recorded, as for any debt of the account.
- "On the account" is the payment method the order was placed with, not that its customer has an account: a bank transfer of the same customer still waits for its money.
- Owner (2026-12-25): yes, it is prepared at once.

Related: docs/memory/commerce/cash-on-delivery-pick-pack.md, docs/memory/ui/dashboard-ops-ship-paid-only.md
