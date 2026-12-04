---
name: bug-hunt-areas-erp-fx-rates
description: The ERP exchange rates bug hunt (2026-12-04): fetching, keeping and using a rate on a document; what it fixed, read clean and left
---

## Which area was hunted?
- `includes/erp/fx.php`, `get_erp_rate.php`, `includes/fn/currency_rates.php` (the history), the rate box of Add Invoice, Add Quote, Add Purchase Order, Add Expense and Add Receipt, the rate kept on a document and its base figures.
