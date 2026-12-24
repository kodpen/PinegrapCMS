---
name: erp-close-remainder
description: Close the remainder: a few cents left on an ERP invoice taken off the account up to config.erp_remainder_limit, what it writes, where it shows, how it is taken back (#19118)
---

## How is a small remainder on an account closed?
- "Close the remainder" on the invoice, for an open remainder at or under `config.erp_remainder_limit` (minor units of the base currency, 0 = no button). Code: `includes/erp/remainder.php`.

Related: docs/memory/erp/erp-invoice-settlement.md, docs/memory/erp/erp-late-paying-customer-hunt.md
