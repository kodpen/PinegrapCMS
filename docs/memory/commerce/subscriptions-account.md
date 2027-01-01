---
name: subscriptions-account
description: The customer's subscriptions in My Account: the section, pause/resume/skip/cancel at period end/update card, ownership, events, the job ending cancelled rows
module: subscriptions_account
---

## Where does the customer see them?
- The my_account system widget's section binding `subscriptions` (designer: "Subscriptions (shop sites; hidden when there are none)"), filled in `_pg_my_account_extras()` by `pg_subscription_customer_view_rows()` + `_view_html()`: product (`subscriptions-product-name.md`), amount + currency, status, next charge date (cancelled: "Runs until"; paused: "Next charge if resumed", nothing once that day has passed), card last 4, the last event.
- Site output, Bootstrap 5.3.8. Ten design templates place it (Florist, Gym, Courses, News and others); every other My Account, the classic page too, shows it under the orders by itself (`my-account-subscriptions-placed.md`); the delivery address and its change: `subscriptions-address-my-account.md`. Which rows: `my-account-subscriptions-all-charging.md`.
- A past_due row whose latest renewal event is `confirm_needed` shows its https link ("Confirm the payment", `pg_subscription_customer_confirm_url()`).

## Which actions, from which status?
- `pg_subscription_customer_actions()`: active → pause, skip (`subscriptions-skip.md`), cancel, update_card; past_due → cancel, update_card (no pause: it would stop the 1/3/7 retries of an unpaid period); paused → resume, cancel, update_card; cancelled/ended → none.
- A running row held for a renewal's outcome (`next_charge_at` 0: pending, unclear, awaiting confirmation) offers no pause (customer, operator, API): the later paid report settles only an active/past_due row (`pg_subscription_renewal_is_held()`); paused, the renewal was lost and the resumed row never due again. A move is offered only when `pg_subscription_transition_allowed()` allows it.
- Each form posts to `subscription_action.php` (POST only, form token, signed in) with `id`, `action`, `send_to` (the page's path, `pg_safe_redirect_path()`). Notices go to the `my_account` liveform.
- `pg_subscription_customer_action($user_id, $id, $action, $return_url, $io)`: the row read by id is refused as `not_found` unless its `user_id` is the customer; moves go through `pg_subscription_store_move()` (shared with the operator's screen, `subscriptions-operator-screen.md`) and `pg_subscription_set_status($id, $to, 'customer', <status read>)`, which writes event `status_<to>` (and the cancel mail).
- A move lost to a concurrent one answers `refused`: set_status refuses a row whose status is no longer the one the action was checked against (#5154).
- update_card, at its own service (another one now: `subscriptions-card-moves-service.md`): the driver's `update_card()` with `return_url` = the page and `order` = the first order (iyzico's card page sends its e-mail); only an https answer redirects, with event `card_update_opened`.

## How does cancel at period end work? (#3183: no proration)
- Cancel moves the row to `cancelled` at once and keeps `next_charge_at`; a cancelled row is never due (`pg_subscription_renewal_due_sql()`), so nothing is charged again. The stored card is forgotten (`subscription_cancel`) unless another live row is charged to it (`subscriptions-iyzico-replaced-card.md`); a refusal is logged, the cancel stands.
- `recurring_payment_job.php` runs `pg_subscription_cancelled_ends_run()` after the renewals: rows with `pg_subscription_cancelled_is_over()` (next_charge_at reached or 0, a skipped day reached (`subscriptions-skip-then-cancel.md`), or cancelled while past_due: `retry_count` > 0) move to `ended`; `status_ended` after a cancel mails nothing.
- The question before a cancel says it ends when nothing paid is left (`pg_subscription_cancel_ends_now()`), else when the paid period ends.
- Membership and folder days run out on their own; a folder without days closes with the subscription (`subscription-folder-access.md`).

## Tests?
- `tests/subscriptions_account_test.php`.

Related: commerce/subscriptions.md, commerce/subscriptions-renewal.md, commerce/subscriptions-stripe.md, api/api-customer-subscriptions.md, commerce/subscriptions-decisions.md
