---
name: erp-till-opening-lock
description: A till's Opening Balance cannot change while the period lock covers a movement of the till; the same figure saves, no correction movement is written, the field is drawn read only (#15949)
---

## When is a till's opening figure held? (#15949)
- When the period lock is set and the till's first movement is dated on or before the lock date. Every balance of the till's book, and the cash flow report's opening (`erp_cashflow_opening()`), rests on the figure, so it is part of what was filed (`erp-period-lock.md`).
- A till with no movement, or whose first movement is after the lock, keeps a free opening figure.
- Architect (2026-12-17): refuse the change; no dated correction movement is written for the operator, no schema change.

## What does the edit screen do?
- Edit Till (`edit_erp_till.php`) draws Opening Balance read only with the lock's sentence under it (`aria-describedby="opening_balance_lock_note"`).
- The POST refuses another figure on the field all the same; the same figure saved again passes, so Name, Type, Bank, IBAN and Status still save.
- The sentence names the way out: enter the difference as a receipt or a payment dated after the lock, or ask whoever keeps the books to move the lock.
- Before, the figure saved and the locked period's balances changed under the accountant.

## Where is the rule?
- `erp_till_opening_lock_note($lock_date, $first_movement_date)` and `erp_till_opening_lock_refusal($lock_date, $first_movement_date, $stored, $sent)` in `includes/erp/till_form.php`; `tests/erp_till_opening_lock_test.php`.
- The below-zero check still does not ask the opening figure (`erp-till-below-zero.md`, #4460).
