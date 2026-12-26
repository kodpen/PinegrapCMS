---
name: erp-credit-owed
description: What an ERP account owes as its credit limit weighs it, erp_credit_owed(): the balance without the deposits to be given back; every place that asks, the two figures on Edit Account (#20387)
---

## Which figure does a credit limit weigh?
- Architect (2026-12-25): the ledger balance without the deposits that are to be given back (`erp-held-deposit.md`). Before, a deposit lowered the balance and so raised what the customer could buy.
- `erp_credit_owed()` (`includes/erp/credit.php`) is the one figure; `erp_credit_owed_sql()` is its twin for lists, over the same fragment (`erp_held_deposit_position_sql()`).
- A deposit set against an invoice is a payment from that moment; one given back changes nothing, at another rate neither (`erp-held-deposit-readers.md`).

## Who asks for it?
- `erp_credit_state()`: issuing an invoice (warning, refusal, the locked check), the draft's warning, Edit Account, the Accounts list.
- `pg_local_order_credit()`: Create Order's "Collect later" and split payments, `POST /orders`. `erp_storefront_on_account_hold()` and `pg_erp_open_account()`: "Put it on my account" at checkout.
- The SQL twin: the "Over their credit limit" filter, its count, the ERP Dashboard and the API's dashboard.
- A list never asks an account at a time: it reads `erp_credit_held_select()` with its rows and hands them to `erp_credit_owed()` as `held_position` (the Accounts list, the API's accounts, "Account needs attention" on orders and pick waves).
- The API's account, which the assistant reads too, answers `credit_owed` (null without a limit).

## What does a person read?
- Each message past the limit names the deposit that is not counted. Edit Account shows "Owed, as the limit counts it" and "Deposit held" side by side under the limit, as the balance above has the deposit off it.

Tests: `tests/erp_held_deposit_test.php`, `tests/erp_credit_over_summary_test.php`.

Related: docs/memory/erp/erp-credit-limit-and-on-account.md, docs/memory/erp/erp-held-deposit.md
