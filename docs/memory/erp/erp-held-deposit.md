---
name: erp-held-deposit
description: A receipt or a payment to a supplier marked "Deposit, to be given back": what the marked money does not cover, how it leaves (Give back, Set against a document), when a mark is refused
---

## What is a held deposit?
- Money taken, or paid to a supplier, that is to be given back: a tenant's deposit, a key deposit. `erp_account_transactions.held_deposit` = 1 (owner, 2026-12-25, `workflow/decisions-made-schema-108.md`).
- It covers nothing: the overdue reminder, Aging, the late payment fee and the reconciliation letter weigh the debt whole.

## How does it leave?
- Only by a move a person makes: "Give back", or "Set against a document", whole or in part.

Related: docs/memory/erp/erp-money-on-account.md, docs/memory/erp/erp-open-deposit-note.md, docs/memory/erp/erp-held-money-named.md
