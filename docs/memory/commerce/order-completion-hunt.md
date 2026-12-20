---
name: order-completion-hunt
description: Bug hunt of order completion (pg_order_complete()): the payment message's receipt language, a market order's total, the reward goal reached twice; what read clean, what was left
module: order_completion
---

## What did the hunt fix?
- A payment service's message (PayTR completes every order so) mailed the receipt in the site's own language though the visitor checked out in `/en/`. `pg_order_complete()` now draws the receipt inside `pg_tr_in_language()` with `pg_order_complete_customer_language($context)` (the `legal_acceptance` language, '' on the visitor's own request); `pg_order_complete_from_payment()` reads the page settings (the fallback subject `lang('Order Receipt #')`) in it too.
- The language is only kept while legal documents or KVKK are on (`orders.legal_acceptance` is written then); left as an issue for the other stores.
- A market order (charged in euros) was logged "Order was completed (1001, ₺50,00, …)" and its new_order bell said the same: the base symbol on the euro figure. `pg_order_complete_money_text()` writes it with the order's own symbol (`pg_order_money_symbol()`), as plain text: the bell escapes `order_total`, so the old `prepare_amount()` showed `&#8378;50,00` literally on every store.
- The same order added its euro total to `visitors.order_total`, which reports sum as base money; the visit now gets `pg_order_base_amount()`.
- Two orders of one account completing at the same moment both read the same reward balance before their add, so both reached the goal: two memberships and two reward e-mails. The add is now `user_reward_points = LAST_INSERT_ID(user_reward_points + ?)`, each request reads its own balance back and `pg_order_reward_goal_crossed()` (pure) decides; an account that is gone reaches nothing (was a PHP warning).
- Tests: `tests/order_completion_hunt_test.php`.

## What read clean?
- The lock (`pg_order_complete_query()`, `mysqli_affected_rows() < 1` → null), the order number under `LOCK TABLES` (a failed query ends the request, the connection drops the lock), every stage after the lock only, the second submit's path in `submit_order.php`.
- From the payment message: the kept values, the amount and installment check, the subtotal check of the lines, the shipping compare-and-set, auto-registration, legal documents, the ERP invoice only after a completion.
- Lines: the fresh stock read, `$stock_left`, the unsigned stop at 0, the out-of-stock flag once, bundles, the hold freed per line, spots under the date's lock; a deleted product (NULL columns) passes every stage without a notice.
- Gift card redemption's compare-and-set, key code, commission rows, private access, contact groups, abandoned campaigns, ship dates and address book.

## What was left?
- The checkout keeps the visitor's language only inside `legal_acceptance`; a store without legal documents still gets the payment message's receipt in its own language (issue).
- A recurring line starting the day after checkout, paid just before midnight: a message arriving after midnight counts it as charged today and refuses the order (subtotal mismatch). Rare; not changed.
