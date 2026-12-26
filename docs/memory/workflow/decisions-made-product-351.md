---
name: decisions-made-product-351
description: Decisions made, product part 351 (2026-12-25, architect): a deposit and the credit limit, the firm's own due debt and a reminder, goods lost in Profit and loss, Collect later without a customer
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-350.md`.
- All of this part is the architect's, settled on a coordinator's question; none is an owner decision.

## Does a deposit raise what a customer may buy on account? (architect, 2026-12-25, #20387)
- No. The credit check, "available" and the over-limit list weigh the debt without the money marked as a deposit (owner poll 495), in both directions; the balance stays the ledger's. The limit's screens show "Owed, as the limit counts it" and "Deposit held" side by side.
- A deposit that is kept counts as a payment from that moment.
- The till row of money given back names its deposit's till row in `erp_cash_transactions.transfer_pair_id`; a reader of transfers asks `doc_type`, and the API and exports give the tie under a name of its own.

## Does what the firm owes an account stop a reminder to it? (architect, 2026-12-25, #20434)
- Yes. After held money, the account's open purchase invoices that are due cover its overdue sales in the same currency, oldest first, for the reminder (mail, text, task, event, stamp) and the late fee, as held money does (`erp/erp-money-on-account.md`). A purchase not yet due covers nothing.
- Nothing is allocated and no document changes. The reconciliation letter says one position; My Invoices, the invoice's e-mail and Aging name the sum.
- The late fee counts the uncovered rest at each run. A switch for a disputed purchase invoice would be a column and is not built.

## Where does Profit and loss show goods that were lost? (architect, 2026-12-25, #20422)
- In a row "Goods lost" under Cost of goods (screen, workbook, dashboard card, API): a return's units said not fit, in the month the goods were received, at cost, and the differences of applied stock counts, a surplus lowering it. Past months get it too.
- The row opens to its parts; its returns part and Returns' "Lost on unfit goods" are one function. A unit repaired and put back on sale stays lost on both screens.

## Whose debt is "Collect later" without a picked customer? (architect, 2026-12-25, #20359)
- The walk-in account's, for every cashier; the choice says so when nobody is picked.

Related: docs/memory/workflow/decisions-made-product-350.md, docs/memory/erp/erp-money-on-account.md
