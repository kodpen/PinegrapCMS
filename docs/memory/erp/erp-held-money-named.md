---
name: erp-held-money-named
description: Money an ERP account holds that no invoice has taken, named to the customer on My Invoices, in the invoice's e-mail and in the reconciliation letter, and set against the late payment fee
---

## Where is a customer told that the account holds money? (#19575)
- My Invoices and the reconciliation letter: per currency the amount held, what the open invoices of that currency come to and what is left after it, then once "Please let us know what this money is for." The open invoices and their sums stay as they are; nothing is allocated by itself.
- The invoice's e-mail says it under Amount due, by hand and automatic (`erp_mail_invoice_held()`, #20195): only money in the invoice's currency, not on the invoice of a paid order, a paid invoice or a return. Before, a customer who had paid a deposit was asked for the whole sum.
- Before, My Invoices and the letter asked for the open invoices, and the late fee ran on, though the money was there.
- A deposit that is to be given back is no such money: it is named in a sentence of its own and lowers no fee (`erp-held-deposit.md`).
- What the firm owes the account on due purchase invoices is named beside it: `erp-own-debt-covers.md`.
- Only while something is open; money in a currency no open invoice has is named with that reason. Currencies are never added together.
- What counts is `erp_aging_unallocated()` alone (`erp-money-on-account.md`), so a deposit for an order not invoiced yet counts too, and a refund given as store credit does not.
- Code: `includes/erp/held_money.php`: `erp_held_money()` the figures, `erp_held_money_texts()` the words (a supplier's letter: "We have paid you ...", and the request is "Please let us know which of your invoices you have set this money against.": the shop sent that money, `erp_held_money_request()`).

- The open invoice of an order that is paid is left out of it on My Invoices and in the late fee: money on the account may be that order's own receipt, so it is no money for another invoice (`erp_held_money_paid_credits()`, `erp-order-paid-invoice-open.md`). The letter keeps the ledger's figures.

## How does it reach a widget or a letter template saved before?
- My Invoices: token `__held_money`, flag `has_held_money`. A tree without the token gets the sentence as a note above its documents (`_pg_acct_invoices_held_note()`).
- The letter: part of `letter.sentence`, so a template the shop saved says it too, and the customer's own statement as well.
- The Reconciliation Letter screen names it in its Balance card.

## How does it lower the late payment fee?
- Day by day (`erp_held_money_history()`, `erp_held_money_cover()`): what is held covers the invoice due first, then the next, in the same currency only, from the day after it came in, as a payment does. Money given back stops covering on that day.
- An invoice that earns no fee (a fee invoice) takes none of it.
- A cancelled receipt and a bounced cheque cover no day: that money never came. Only there does a past day differ from the aging report, which gives the ledger as it stood.
- The fee panel, the draft's notes and the API (`unallocated`, `unallocated_off`) say how much it took off; with nothing left to charge the panel says so.

## What happens when the money is allocated by hand later?
- An allocation counts from its receipt's date, so the next calculation covers that invoice from then on instead of the oldest one.
- Days an issued fee charged stay charged and are never opened again: the next fee starts after `late_fee_through`. An issued fee and a waiting draft keep their figures.

Tests: `tests/erp_held_money_test.php`, `tests/erp_kitchen_to_order_test.php`.

Related: docs/memory/erp/erp-money-on-account.md, docs/memory/erp/erp-late-fee.md, docs/memory/erp/erp-reconciliation-letter.md
