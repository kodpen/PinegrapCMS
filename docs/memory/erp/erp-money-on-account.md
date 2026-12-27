---
name: erp-money-on-account
description: Money an ERP account holds that no document has taken: how it is measured per currency, when it stops the overdue reminder, where Aging and the invoice screen show it
---

## When does money on an account stop a payment reminder?
- Architect (2026-12-24): no reminder goes out while the account's unallocated money covers what is open, and Aging shows the unallocated amount beside the open one. Nothing is allocated by itself; the figures say what is there.
- After it the firm's own due debt to the account covers the same way: `erp-own-debt-covers.md`.
- Weighed against the account's documents past the reminder threshold, put-off and announced ones included, as money covers what fell due first. Documents not due yet or under the threshold do not count: 300 held, 300 overdue and 500 due next month, no reminder.
- The money is set against the oldest of them first (architect, 2026-12-24), so the list and the sum left to pay agree. Part cover (150 held, two of 100 overdue): the reminder lists both and says 50 is left.
- When the money pays every document a mail would list, no mail goes (`erp_overdue_money_owed()`), also after a paid order's document has dropped out of the list.
- `erp_overdue_notify_sort()` (`includes/erp/notify.php`, pure) decides. A covered document gets no mail, text message, collection task, `erp.invoice.overdue` event or stamp, so it is new again once the money is gone.
- The staff's digest counts the covered documents and names what each account holds, money in another currency too; the customer reads only of their documents' currency. A run with covered documents alone sends no digest.

## How is the money measured?
- One definition, `erp_open_deposit_credit()`: the open documents less the ledger's position, never below 0. The invoice screen reads it for one account (`erp-open-deposit-note.md`); `erp_aging_unallocated($open_rows, $direction, $as_of)` (`includes/erp/aging.php`) for many in one query, for any day: a post-dated cheque counts from its own date. A test pins both to one another. The balance does not say it: 4,260 owed with 1,000 left on account reads 3,260.
- `$open_rows` is `erp_aging_invoices('', $day)`: both directions, not filtered to the overdue, as a sale and a purchase of one account stand in one ledger.
- An opening debt is covered first, so money for it is not free. Money given back, a cancelled receipt and a bounced cheque cancel out in the ledger. Exchange differences (`fx_diff`) are left out.
- The credit of a return on a paid invoice and an opening credit count, though no receipt stands for them: that customer owes nothing.
- On a supplier it is what the firm has paid ahead.
- A receipt marked "Deposit, to be given back" is left out of both, so it stops no reminder (`erp-held-deposit.md`).

## Why are currencies kept apart?
- A receipt closes only a document in its own currency (`erp_settlement_allocate()`), so 300 EUR stops no reminder for 200 GBP.
- Aging's column is in the base currency like the rest of its row, at the average rate the money was booked at, with the foreign amount under it, rounded to the base currency's smallest unit (whole yen; ¥20,543.99 before #20989, #20962). No rate of today is used.

## Where is it shown?
- To the customer on My Invoices and in the reconciliation letter; it also lowers the late payment fee: `erp-held-money-named.md`.
- `erp_aging.php` both sides, its CSV and the API's aging report (`unallocated`), all through `erp_aging_report()`. The amount is never taken off the total.
- The "Overdue reminders" card of Edit Invoice says when no reminder goes out because of the money (phase `covered` of `erp_overdue_invoice_state()`). The card puts it off or resumes it; by hand: `workspace/assistant-chain-overdue-reminder.md`.

Tests: `tests/erp_money_on_account_test.php`, `tests/erp_overdue_money_held_test.php`.

Related: docs/memory/erp/erp-overdue-reminders.md, docs/memory/erp/erp-aging-and-due-date.md, docs/memory/erp/erp-open-deposit-note.md, docs/memory/erp/erp-held-deposit.md
