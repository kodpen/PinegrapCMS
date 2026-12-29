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

## Why does a typed invoice not weigh the orders on account that wait for their invoice?
- Architect (2026-12-28), for 2026.11.0: it is meant, not a fault. The shop's doors (checkout, Create Order, `POST /orders`) add them to what is owed (`erp_storefront_on_account_pending()`); an invoice typed in the ERP is refused on what is owed alone, since it may be typed for one of those orders, which would then count twice.
- Its warning names them: `erp_credit_invoice_warning()`, the one sentence of the draft's screen, the issued invoice's and the assistant's answer. Past the limit it adds up to five order numbers and their sum; within it, it speaks when they take the account past it. The order the draft is made from is left out.
- The orders are one condition, `erp_storefront_on_account_waiting_sql()`, and one sum, `erp_storefront_on_account_waiting()`. No figure of the account, the lists, the dashboards or the API counts them.
- Counting them in the refusal too is the owner's question, #22929.

## Does a paid order on account without an invoice still use the limit? (#23047)
- No. An unpaid one counts whole; a paid one only up to the money that stands on the account with no document to take it (`erp_storefront_paid_orders_held()`, `erp_storefront_unallocated()`). Such money may be the order's receipt, which has lowered the balance already, so the payment frees the limit once. Before, it counted whole.
- The balance alone does not tell whether a receipt was entered: an open invoice hides it, a deposit to be given back looks like one.
- Money in the order's own currency is met first, at the rate it was booked at. A typed invoice's own order takes its receipt with it.
- Kept: money held for another reason (store credit, part of an unpaid order) is taken for the paid order's receipt, so the limit is freed later, never twice. A receipt matched to another open invoice pays that invoice.
- A cancelled order leaves the sum; a return needs an invoice.

Tests: `tests/erp_on_account_paid_test.php`, `tests/erp_held_deposit_test.php`, `tests/erp_credit_waiting_orders_test.php`, `tests/erp_credit_over_summary_test.php`.

Related: docs/memory/erp/erp-credit-limit-and-on-account.md, docs/memory/erp/erp-held-deposit.md
