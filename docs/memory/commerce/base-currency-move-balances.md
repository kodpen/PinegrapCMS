---
name: base-currency-move-balances
description: Base currency move, balances (BC3, #18445): gift cards, store credit, unpaid commissions; how each is converted once and not spent before, requests under way, what is left open
module: base_move_balances
---

## What is converted?
- `gift_cards` amount and balance (cards and store credit), `commissions.amount` not paid yet, `recurring_commission_profiles.amount`, with `pg_base_move_amount()`; rows older than the move's opening only (by id).
- A referral's commission row is converted although it is `paid`: its amount is what a cancelled order takes back from the card or a restored one gives again. Any other paid commission stays: set back to unpaid by hand later, it still has its old figure.
- Not touched: a Givex card, the lines of past uses (`applied_gift_cards.amount`, `new_balance`). A card gets a line in `notes` with its old figures and the mark `[USD>EUR <time>]`.
- A move whose amounts would not fit INT UNSIGNED at the rate is refused when it is opened.

## How is a card converted once, whoever does it?
- Amounts, line and mark are one UPDATE, made only to a card without the mark, under the lock a submit holds (`pg_gift_card_use_<id>`).
- A request that needs a card calls `pg_base_move_settle('gift_cards', $ids)`: converted there and then, at most 0.15 s in the trials whatever the shop's size. After 10 s (a checkout holds it): false, not used.
- Commissions and profiles have no mark: the request works on the job's part until its row is through.
- Staff's form and the API write notes anew, so they wait for the whole table first.

## What happens to each way of spending while the job runs?

| Way | Rule |
|---|---|
| Checkout | the cards are converted before the submit locks them, and again before `pg_order_card_rate_for()` gives the rate |
| Payment's answer to an older cart | the job brings `applied_gift_cards.old_balance` in line with the card |
| Checkout begun before the change | holds its cards: ends in the old base, the card is converted after it; without the lock the rate is times the move's |
| Refund onto a card | new base; an order in a third currency not rebased yet is read times the move's rate (`pg_base_move_third_rate()`) |
| Points, referral reward | settings still of the old base are converted when read, until a part named `settings` is through (`pg_base_move_settings_rate()`) |
| Credit issued by a request begun before | converted right after it is written (`pg_base_move_request_card()`) |
| Void, take-back, expiry, staff's balance | the card is converted first; a form opened before is refused with the new balance |
| Commission set paid, daily commissions | the row or the profiles first |

## What is left open?
- `pg_order_complete_gift_cards()` reads `old_balance` before it asks the rate: an answer that comes in the seconds before the job is through the cards, at a rate above 1, takes too little and the order waits for payment.
- A card converted down by half a unit can leave an order asked in the old base a few minor units short (3 to 9 at 0.024): it then waits for payment.
- `recurring_payment_job.php` does not ask for the profiles yet: a renewal before the job reached one writes its old amount (`pg_base_move_settle('recurring_commission_profiles')` before `pg_subscription_renewals_run()`).
- An order's completion begun before the change writes its commission and profile in the old base.
- A card written between `pg_base_move_start()` and the base's write is missed: the door calls them one after the other.
- A new card typed on a form opened before the change is taken in the new base.
- MySQL before 5.7 holds one named lock a connection: a checkout under way is not waited for there.

## How was it tried?
- 12,000 to 20,000 cards, InnoDB and MyISAM, rates 0.8, 41.375, 0.02417, two runs at once, killed 18 times, up to 3,000 payments meanwhile: every card once, to the unit (2026-12-23).

Tests: `tests/base_move_balances_test.php`.

Related: docs/memory/commerce/base-currency-move-job.md, docs/memory/commerce/base-currency-move-parts.md, docs/memory/commerce/gift-card-use-at-submit.md
