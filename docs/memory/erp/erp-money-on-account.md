---
name: erp-money-on-account
description: Money an ERP account holds that no invoice has taken (unallocated receipts): how it is measured per currency, when it stops the overdue reminder, where Aging shows it
---

## When does money on an account stop a payment reminder?
- Architect (2026-12-24): no reminder goes out while the account's unallocated money covers what is open, and Aging shows the unallocated amount beside the open one. Nothing is allocated by itself; the figures say what is there.

Related: docs/memory/erp/erp-overdue-reminders.md, docs/memory/erp/erp-aging-and-due-date.md, docs/memory/erp/erp-invoice-settlement.md
