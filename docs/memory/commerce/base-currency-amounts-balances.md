---
name: base-currency-amounts-balances
description: Base currency count, balances: gift cards, store credit, ERP accounts and tills, unpaid commissions, reward points, Givex; what a move does to money owed to a customer or held in a till
module: store_credit
---

## Which balances are kept in the base currency?
Minor units unless said. Marks: `base-currency-amounts.md`.

| # | Column | Own code | Written by → read by | After a move |
|---|---|---|---|---|
| 1 | `gift_cards` balance, amount, kind `gift` | none | Create Gift Card, a sold card, checkout → Gift Cards, checkout, API | $50.00 left is €50.00 left and is spent as that [T] printed, spending [R] |
| 2 | `gift_cards` balance, amount, kinds `points`, `refund`, `manual`, `referral` (store credit) | none | `pg_credit_issue()` → My Account, checkout, API | as 1 [T] |
| 3 | `erp_accounts.balance` | none, always base | sum of `erp_account_transactions.amount_base` → account, aging, credit limit | relabelled; rebuilt from the ledger to the same figure [T] |
| 4 | `erp_accounts.balance_fc` | `erp_accounts.currency` | the ledger, for an account in another currency → account | an account marked with the old base now counts as foreign and prints a second figure that was never filled: $0.00 [T] |
| 5 | `erp_cash_accounts` balance, opening_balance | `currency`, filled or `''` | receipts, transfers → Cash and Bank | see below [T] |
| 6 | `user.user_reward_points` | points, no money | orders → My Account | the points stay; their worth follows `credit_points_per_unit` (settings) [R] |
| 7 | `commissions` unpaid (pending, payable) | none | as past row 10 → Commissions totals, My Account | what the shop owes an affiliate is relabelled [T] |
| 8 | Givex cards | held at Givex | checkout → checkout | the balance is not here; the site sends and reads it as base units [R] |

- A booking deposit has no balance of its own: it is an order (`bookings.order_id`, past row 1).
- An application's or a form's fee is an order too (`forms.order_id`).

## What happens to a till?
- FX on: a till marked `USD` is no longer in the base, so it leaves every base total. Cash and Bank went from $34,945.36 to €0.00; the Cash Flow report left out the opening balances (13,400.00) but kept the movements, so its opening went from 27,425.41 to 14,025.41 [T].
- A till with `''` is read as the new base (`erp_transfer_till_currency()`) [R].
- FX off: every till is read as base whatever its code, so the figure is relabelled [T].

## Which rate does a refund as store credit take?
- `pg_order_card_rate()`: 1.0 for an order without a charged currency, so $10.00 back is €10.00 of credit [R].
- A market order's own `charged_rate`, to the old base: 100.00 TRY at 0.025 gave 2.50 of credit in the new base, where the new rate gives 2.00 [T].

## Where is a balance logged?
- A gift card or a credit has no movement table: its history is `applied_gift_cards` (uses), `notes`, the Site Log and, when on, the audit trail.
- An ERP account's balance is the sum of its ledger rows: a changed balance without a row is undone by the next refresh (`erp_account_refresh_balance()`) [R].

Related: docs/memory/commerce/market-gift-card-credit.md, docs/memory/commerce/base-currency-amounts.md
