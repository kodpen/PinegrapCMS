---
name: transfer-buyer-bank-account
description: Where a buyer who pays by bank transfer reads the shop's bank and IBAN (payment step, order page, order e-mail), which ERP bank account is taken, and when nothing changes
---

## Which bank account does a buyer who pays by transfer read?
- With the ERP on, the first active bank account of the accounts' own order that carries an IBAN in the order's currency. An account in another currency is never offered.
- Without the ERP, without such an account, on an order on the customer's account or paid on delivery, nothing is added and the method keeps its name.

Related: docs/memory/erp/erp-awaiting-transfer-orders.md, docs/memory/commerce/cash-on-delivery.md
