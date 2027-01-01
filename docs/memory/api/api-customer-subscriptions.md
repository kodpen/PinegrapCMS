---
name: api-customer-subscriptions
description: GET /customers/{id}/subscriptions, the pause/resume/skip/unskip/cancel moves with dry_run
---

## What does GET /customers/{id}/subscriptions answer?
- Route `customers.subscriptions`, scope `customers:read`, handler `api_customers_subscriptions()` (`includes/api/resources/customers.php`), object `Subscription` (`api_subscription_schema()`).
- Rows of `subscriptions` whose `user_id` is an account with `user.user_contact` = the customer, newest first, cursor paged by id. Product name from the first order's line, else the product. Never `card_ref`, `remote_id` or `driver`.
- `GET /subscriptions` shares the object. `order_number`, `customer_name`, `customer_email`, `card_last4` and `delivery_address` are null without `orders:read` (`api-subscriptions-list.md`).
- `actions`: `pg_subscription_customer_actions()` minus `update_card` (the card page needs the customer's browser), so the same moves My Account offers.
- `skipped_date`: the day of a delivery left out, until the next charge; null for none. `access_ends_date`: the last day of its folder access when that skip leaves days without it; null for none or paused.
- Legacy gateway profiles (`recurring_payment_*` columns) are not listed. No table → empty list.

## How do the moves work?
- `POST /customers/{id}/subscriptions/{subscription_id}/pause|resume|skip|unskip|cancel`, scope `customers:write`, `dry_run`.
- `api_customer_subscription_row_or_fail()`: row rule (`api_customer_reachable_or_fail()`), the row read with the customer's accounts (another customer's = 404); `api_customer_subscription_move_check()`: refusal words from `pg_subscription_operator_refusal()` as 409 `subscription_move_refused`. Then `api_dry_run_stop()`, then `pg_subscription_store_move()` with `pg_subscription_customer_io()`: same event, mail, card forgetting and webhook as My Account and the operator screen.
- `skip` and `unskip` take an optional `date`, the day the caller read (site time zone); another day than the row's is 409. Their dry run answers the new `next_charge_at`, that of a skip `access_ends_date` too.
- The delivery address (`POST …/address`, `GET …/addresses` under `customers:addresses`): `commerce/subscriptions-address-shop.md`.
- History detail `api: <application name> (#<app id>)` (`api_subscription_move_detail()`), shown on the Subscriptions screen as "Application: <name>".

## Whose right does a move ask?
- Architect (2027-01-01): an application opens no more than its owner's screens, so every call that changes a subscription also asks its owner for the right of the Subscriptions screen (`view_subscriptions.php`). The key's own permission stays `customers:write`.
- `api_owner_opens_subscriptions()` (`includes/api/scopes.php`) answers it from `api_owner_scopes()`; the right is written nowhere else. While the shop is off it follows the screen: open as long as a subscription is held.
- `api_customer_subscription_row_or_fail()` asks it (`api_subscriptions_open_or_fail()`) before any row is read, a dry run included, and refuses as for a permission the key does not hold. A new move takes its row there; the test reads the moves from the route table. The reads ask the same (`api-subscriptions-list.md`).

## How are the product and the quantity changed?
- `GET …/choices` and `POST …/change`: `commerce/subscriptions-change-shop.md`. `api_customers_subscriptions_change()` gives 422 for what cannot be chosen, 409 `subscription_move_refused` for its status, or when `amount`, `date` or `state` is no longer what the dry run said.
- An answer is an object of `field_id`, `value` and, for a further piece, `unit`: a list, a missing `value` (null empties), two for a field that takes one and a day not written YYYY-MM-DD are 422 on `answers` (#24026). `next_charge_at` is null for a paused one whose day has passed.

## Tested?
- `tests/api_customer_subscriptions_test.php`.

Related: api/api-subscription-webhooks.md, commerce/subscriptions-account.md, api/api-webhook-events.md, api/api-dry-run.md, commerce/subscriptions-decisions.md
