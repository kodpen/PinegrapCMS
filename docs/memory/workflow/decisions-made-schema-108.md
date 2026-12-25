---
name: decisions-made-schema-108
description: Decisions made, schema part 108 (2026-12-25, polls 492, 494 and 495), owner: the tables of a withdrawal statement, the order line that made a form record, a receipt marked as a deposit
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-schema-107.md`.

## How is a withdrawal statement stored? (owner, 2026-12-25, agent channel poll 492, message 7726)
- In tables of its own, as a statement is no return: it is received before the goods leave, for a service and where the shop has returns off, and is kept unchanged as evidence.
- `order_withdrawals` and `order_withdrawal_items`; `order_returns.withdrawal_id` INT UNSIGNED NOT NULL DEFAULT 0 ties a return to its statement; `products.withdrawal_exempt` VARCHAR(16) NOT NULL DEFAULT '' marks a product with no right of withdrawal by its reason. The columns: `plans/withdrawal-online-rules.md`.
- Not chosen: the tables without the product mark; columns on `order_returns`.
- The 15th turn on the open version's migration file.

## Does a form record keep the order line that made it? (owner, 2026-12-25, poll 494)
- Yes, one column: `forms.made_by_order_item_id` INT UNSIGNED NOT NULL DEFAULT 0, indexed. The order is read through `order_items`.
- Why: a product's sale opens a form record of its own, and neither showed the other; `forms.order_id` already means the order that pays the form's fee.
- Written when the order completes; older orders get no link, never a guessed one. Not chosen: an order column beside it; no link.
- The 14th turn on the migration file.

## Can a receipt be marked as a deposit? (owner, 2026-12-25, poll 495)
- Yes: `erp_account_transactions.held_deposit` TINYINT UNSIGNED NOT NULL DEFAULT 0, for a receipt and for a payment to a supplier.
- Why: money no document has taken covers what is overdue (architect, 2026-12-24), so a tenant behind with the rent who had paid a deposit got no reminder and no late fee.
- Marked money covers nothing in the reminder, Aging, the late fee and the reconciliation letter and stands on a line of its own. It leaves only by a person's move: given back, or set against a document.
- Not chosen: no column, the deposit kept on an account of its own. The 16th turn on the migration file.
