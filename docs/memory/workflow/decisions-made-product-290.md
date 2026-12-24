---
name: decisions-made-product-290
description: Decisions made, product part 290 (2026-12-23, owner poll 367): changing the base currency of a shop that has sold asks whether it was wrong all along or the shop moves; what each answer does
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-289.md`.

## What does a changed base currency do in a shop that has sold? (owner, 2026-12-23, agent channel poll 367, message 5551, #18273)
- Before (read in the code): making another currency the base only rebased the rates (`commerce/currency-form-rules.md`). No amount was converted, so an old order of 1,000 TRY read as 1,000 EUR on screens, reports and exports, and its refund could be asked in EUR; gift card and store credit balances likewise.
- It cannot be converted without asking: a shop that corrects a currency left wrong at the installation makes the same change, and its amounts are already right.
- Owner (2026-12-23): "Kaydederken sorulsun". Not chosen: no change of the base after the first order; the warning alone.
- Asked on the save, only while the shop has orders, gift cards or store credit; without them the change saves as before.
- "It was wrong all along": as before. The rates are rebased and no record is written.
- "The shop moves to the new currency": old orders keep their own currency (1,000 TRY still reads 1,000 TRY and is refunded in TRY), reports add them at the rate of the change, and balances are converted at that rate.

## How is the move kept? (architect, 2026-12-23)
- No column and no table. An order already keeps the currency it was charged in and its rate (`orders.charged_currency`, `charged_rate`, `commerce/order-charged-currency.md`): the move writes the old base's code and the rate onto orders that had none. No stored total is rewritten.
- An order charged in a third currency has a rate to the old base: it is rebased to the new one.
- One rate for every record: the one the save's rebase uses. It is written to the Site Log.
- Balances are converted with `round()`, never cut.
- The writing is a job that goes on where it stopped; until it ends a second change of the base is refused. Its place is kept in `config_text`.
- The API asks the same: a change of the base that carries no answer is refused while the question applies.
- Open, for the owner once the count of amounts is in: whether prices, shipping, discount and coupon amounts and minimums are converted by the move. The poll did not ask it.
- Built (2026-12-23): `commerce/base-currency-overview.md` names the files of the move.

Related: docs/memory/commerce/currency-form-rules.md, docs/memory/commerce/order-charged-currency.md, docs/memory/commerce/markets-overview.md
