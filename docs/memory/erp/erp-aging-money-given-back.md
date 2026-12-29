---
name: erp-aging-money-given-back
description: Money given back that no money on account covers, in Aging: named beside the account ("Also owes ... that no invoice explains"), never aged, not in the total (erp_aging_unexplained())
---

## What does Aging say of money given back that nothing covers?
- Architect (2026-12-29): it is named beside the account's row and does not age. Such money is no document and has no due date (#23182).
- How it comes about: a customer's payment covers an invoice, is taken back later, and money had been given back meanwhile. The account's balance is above its open invoices; before, Aging and the balance differed with no word on why.
- Under the account's Total: "Also owes 50.00 that no invoice explains", a note under the table, the CSV's "Owed beyond invoices", `unexplained` in the API. In no bucket and not in the total, as "We owe, due" (`erp-own-debt-covers.md`).

## How is it counted?
- `erp_aging_unexplained()` (`includes/erp/aging.php`): the balance on the report's day less the open sales invoices, by currency (`erp_aging_unallocated_fold()` read from the other side). Purchases the firm still owes are "We owe, due" and make it smaller here.
- What is left of an opening balance entered in one sum explains its own part (`erp_openings_left()`): the note under the table names it already.
- Limits: an account with no open invoice has no row in Aging, so nothing is named there; the purchase side names nothing.

Tests: `tests/erp_aging_unexplained_test.php`. Related: docs/memory/erp/erp-aging-and-due-date.md, docs/memory/erp/erp-money-on-account.md
