---
name: subscriptions-skip
description: "Skip next delivery" of a store-run subscription and its take back (#20546): who is offered it, what moves, one skip until the next charge, the day the form sends, no order, who is mailed, no column
module: subscription_skip
---

## What does a skip do?
- `next_charge_at` moves to the next date of the subscription's own series (`pg_subscription_price_series_after()`), so the billing day stays: 28 February left out of a series from 31 January is charged on 31 March. An event `skipped` is written; no order, no charge, no invoice for the period left out.
- A number of payments stays and its end moves by one period: the count reads the `renewed` events alone.
- A price change told for the date left out stays told and is charged at the first charge after it, with no second notice.
- A folder without days closes: `subscription-skipped-month-closes.md`.
- Access or a membership that ends before the later charge is named in the question and beside the new date, with no mail: `subscriptions-skip-ends-access.md`.
- An amount told for a day stays with that day and does not move with the charge, so the question before a skip and its take back names the new day and what it takes (`pg_subscription_skip_amount_text()`).
- A skip sends no mail, as pause and resume. The new date stands on the screens.
- Architect (2026-12-28): when someone else moves the day a customer was told, the customer is told. A skip the customer made and staff, the assistant or the API take back sends the `subscription_updated` mail with both days (`charge_moved`, `pg_subscription_skip_is_customers()`; one that names nobody counts as the customer's).
- The shop's own skip taken back sends that mail only when a `changed` or `price_notice` event was written while it stood (`skip_told`, `pg_subscription_skip_customer_heard()`): its mail named the later day, and nobody is charged earlier than they were told without a word. The mail names both days and the amount.
- Before that press both days are named, and that the shop has to tell the customer where no profile is on (`pg_subscription_skip_back_shop_question()`).

## When is it offered?
- Active, no failed try, a next charge after today, no open `renewal_sent` event, and something is delivered (the first order's line has a recipient): `pg_subscription_skip_refusal()`.
- Not before the first charge of a line that started later: its first box is already sent and not yet paid.
- One at a time: refused while the last of the events `renewed`, `skipped` and `skip_taken_back` is `skipped`. Who wants a longer break pauses.
- The rules read facts beside the row (`pg_subscription_skip_facts_sql()`). A row read without them is offered neither move.

## How is it taken back?
- "Take back the skip" (action `unskip`, event `skip_taken_back`), while the day left out is after today and nothing was charged since: the next charge returns to that day. It may then be skipped again.
- The day left out is read from the `skipped` event's detail: `<Y-m-d> <who>`.
- A subscription cancelled while a skip stands runs until the day left out: `subscriptions-skip-then-cancel.md`.

## Who makes it?
- My Account, the panel's Subscriptions screen, the API (`api/api-customer-subscriptions.md`) and an assistant's proposal a person applies (`workspace/assistant-subscription-moves.md`), all through `pg_subscription_store_move()` under the renewal's lock; the row is read again inside it.
- Each written skip is announced as `subscription.skipped`, its take back as `subscription.skip_taken_back`, so a listener is not left with the wrong date (#22575). A flow starts on the first alone.
- The form sends the day it showed (`day`): another day than the row's is refused, so a press on an old page writes nothing.
- The designer's sample of the section draws neither button.

Tests: `tests/subscription_skip_test.php`.

Related: docs/memory/commerce/subscriptions-account.md, docs/memory/commerce/subscriptions-resume-charge-date.md, docs/memory/commerce/subscriptions-move-lock.md, docs/memory/commerce/subscriptions-price-notice.md
