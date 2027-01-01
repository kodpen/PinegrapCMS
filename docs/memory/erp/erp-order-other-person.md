---
name: erp-order-other-person
description: An order that names another person than its customer's card, without a company: the automatic invoice waits, the documents card says why and shows both names, bell and log no name (#24009)
module: order_billing
---

## Which order waits?
- One whose billing name is another person's than the contact card's, with no company on the order, while the invoice would go to the customer's own account, there already or opened by the invoice itself. The automatic invoice is not issued; before, the order of Jane Doe was invoiced by itself to John Smith's firm (#24009).
- Architect (2027-01-01): it waits, on the ground of the owner's decision of 2026-10-23 (warn and hold, #1307, `erp-order-tax-number-difference.md`): no invoice goes out by itself to somebody other than the order says.
- An order bound to another account (`orders.erp_account_id`) does not wait.
- The names are compared by `pg_order_billing_from_contact()`, the rule of `commerce/order-preview-asks-billing-rule.md`: letter case and spare spaces are no difference, nor is a card or an order that names nobody.

Related: docs/memory/erp/erp-auto-invoice.md, docs/memory/erp/erp-order-tax-number-difference.md
