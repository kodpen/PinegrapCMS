---
name: subscriptions-account
description: The customer's subscriptions in My Account (slice 5a): the my_account "subscriptions" section, pause/resume/cancel at period end/update card, ownership, events, the job ending cancelled rows
module: subscriptions_account
---

## Where does the customer see them?
- The my_account system widget's section binding `subscriptions` (designer: "Subscriptions (shop sites; hidden when there are none)"), filled in `_pg_my_account_extras()` by `pg_subscription_customer_view_rows()` + `_view_html()`: product (`subscriptions-product-name.md`), amount + currency, status, next charge date (cancelled: "Runs until"; paused: "Next charge if resumed", nothing once that day has passed), card last 4, the last event.
- Site output, Bootstrap 5.3.8. In several design templates (florist, gym, courses, news), in no starter; the delivery address and its change: `subscriptions-address-my-account.md`. The legacy `get_my_account.php` page shows nothing.
- A past_due row whose latest renewal event is `confirm_needed` shows its https link ("Confirm the payment", `pg_subscription_customer_confirm_url()`).

## Which actions, from which status?
- `pg_subscription_customer_actions()`: active → pause, cancel, update_card; past_due → cancel, update_card (no pause: it would stop the 1/3/7 retries of an unpaid period); paused → resume, cancel, update_card; cancelled/ended → none. A running row held for a renewal's outcome (`next_charge_at` 0: pending, unclear, awaiting confirmation) offers no pause (customer, operator, API): the later paid report settles only an active/past_due row (`pg_subscription_renewal_is_held()`); paused, the renewal was lost and the resumed row never due again. A move is offered only when `pg_subscription_transition_allowed()` allows it.
- Each form posts to `subscription_action.php` (POST only, form token, signed in) with `id`, `action`, `send_to` (the page's path, `pg_safe_redirect_path()`). Notices go to the `my_account` liveform.
- `pg_subscription_customer_action($user_id, $id, $action, $return_url, $io)`: the row read by id is refused as `not_found` unless its `user_id` is the customer (no hint the id exists); moves go through `pg_subscription_store_move()` (shared with the operator's screen, `subscriptions-operator-screen.md`) and `pg_subscription_set_status($id, $to, 'customer', <status read>)`, which writes event `status_<to>` (and the cancel mail).
- A move lost to a concurrent one answers `refused`: set_status refuses a row whose status is no longer the one the action was checked against, so a pause checked on an active row never lands on a row a failed renewal moved to past_due meanwhile (#5154).
- update_card, at the service it is charged through (another one now: `subscriptions-card-moves-service.md`): the driver's `update_card()` with `return_url` = the page and `order` = the first order (iyzico's card page sends its e-mail, empty before; `subscription_card.php` too); only an https answer redirects, with event `card_update_opened`.

## How does cancel at period end work? (#3183: no proration)
- Cancel moves the row to `cancelled` at once and keeps `next_charge_at`; a cancelled row is never due (`pg_subscription_renewal_due_sql()`), so nothing is charged again. The stored card is forgotten (`subscription_cancel`) unless another live row is charged to it (`subscriptions-iyzico-replaced-card.md`); a refusal is logged, the cancel stands.
- `recurring_payment_job.php` runs `pg_subscription_cancelled_ends_run()` after the renewals: rows with `pg_subscription_cancelled_is_over()` (next_charge_at reached or 0, or cancelled while past_due: `retry_count` > 0) move to `ended`; `status_ended` after a cancel mails nothing.
- Membership days and folder access were bought per paid order, so they run out on their own.

## Tested?
- `tests/subscriptions_account_test.php` (stand-in io: ownership, each allowed/refused move, events, shared card, card page, period end, section forms).

Related: commerce/subscriptions.md, commerce/subscriptions-renewal.md, commerce/subscriptions-stripe.md, api/api-customer-subscriptions.md (the same moves over the API), commerce/subscriptions-decisions.md
