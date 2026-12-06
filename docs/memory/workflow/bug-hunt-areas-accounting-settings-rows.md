---
name: bug-hunt-areas-accounting-settings-rows
description: Bug hunt of Site Settings › Accounting folded rows (2026-12-06, #13898): the four faults fixed and what read clean
module: accounting_settings_fold
---

## What did the hunt read?
- `includes/fn/accounting_settings_fold.php`, `includes/settings/accounting.php`, `accounting.save.php`, the ERP lines of `includes/settings/prep.php`, the cards of `includes/erp/settings_cards.php`, `includes/settings/fold.php`; tests `settings_accounting*_test.php`.

## What did it fix?
- Walk-in sales account wiped: an account made inactive or no longer a customer left the Sales row's select, which fell back to None, so any save wrote 0. `pg_accounting_walkin_option()` keeps it as the picked option; the Sales line names it.
- Reminders and notices pill read Off with the overdue reminder off and a notice on; it is On while either is on.
- Foreign currency line named a stored currency no longer in the store's currencies: not ticked, dropped by the next save. `pg_accounting_fold_currency()` takes the listed codes.
- Documents line said "Series PGF" for an empty series, which the save stores while the module is off and issuing refuses; it says "No invoice series".
- Test: `tests/settings_accounting_rows_hunt_test.php`.

## What read clean?
- Every field is saved under the column it is drawn for; a part drawn only once its column exists is saved only then, and the hidden E-Invoice and e-Fatura threshold cards still post. Radio choices always have one checked (prep normalises the stored value). The pane opens for role ≤ 2 and the ERP cards for role < 3 (`erp/erp-settings-cards.md`).
