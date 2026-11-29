---
name: erp-account-lead-days
description: erp_accounts.lead_days (11.0.251, #10654): the supplier's typed lead time, saved on every account save, clamped 0 to 365; the account card's Lead time field
---

## How is `erp_accounts.lead_days` saved?
- `erp_account_save()` writes it on every save (clamped 0 to 365), like `payment_days`; every full-row builder passes the stored value (API PATCH, e-document sync, CSV merge, Workspace change). The account card's Lead time field changes it from the panel.

Related: docs/memory/erp/erp-stock-plan-forecast.md, docs/memory/erp/erp-account-save-partial-writes.md
