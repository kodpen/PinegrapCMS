---
name: api-subscriptions-list
description: GET /subscriptions and /subscriptions/{id} (customers:read): every store-run subscription with its customer, the filters, updated_since on subscriptions.updated_at, the user-role row rule
---

## What does GET /subscriptions answer?
- Routes `subscriptions.list` and `subscriptions.get` (`includes/api/resources/subscriptions.php`), scope `customers:read`, the `Subscription` object of `GET /customers/{id}/subscriptions`.
- `customer_id` (the account's `user_contact`, null when the account is no contact), `customer_name` from the first order and `customer_email`, the account's current one (`commerce/subscriptions-address-shop.md`).
- The columns come from `api_customer_subscriptions_select_sql()` (`resources/customers.php`), which joins `orders` and `user`; never `card_ref`, `remote_id` or `driver`.
- `order_number`, `customer_name`, `customer_email`, `card_last4` and `delivery_address` are order billing, delivery and payment data: `api_subscription_present($row, $order_data)` gives them only when `api_subscription_order_data_shown(api_current_scopes())`, i.e. the key holds `orders:read` beside `customers:read` (the effective scopes already carry the owner's e-commerce ceiling); else null, `customer_id` stays.
- Before this a `customers:read` key (a contacts-only owner too) read them although the subscriptions screen is an e-commerce screen; the same shape as the event reservations fix (#7197).
- Filters: `status` (the stored statuses, whitelisted, not escaped), `customer_id`, `product_id`, `order_id`, `updated_since`. Cursor on (`updated_at`, id) ascending, like `GET /commissions`, so a sync walks forward without repeats.
- `updated_at` moves on every writer: the create, a status move, a renewal outcome, a card change in the renewal, a told price change (`pg_subscription_event_write()` of `price_notice`, since `new_amount` changes), an erasure. Legacy gateway profiles are not listed; no table → empty list.
- `updated_at` on each row is what `updated_since` compares and the cursor walks: without it a sync could not tell where its next read starts.
- `next_charge_at` is `pg_subscription_operator_next_charge()`, the screen's rule: null for an ended row, one cancelled with a payment due and a held one. The stored date stays on such rows, and the API used to show it as a charge to come.
- The moves stay on the customer routes (`api-customer-subscriptions.md`).

- The single read is `SubscriptionDetail`: the same fields and `answers`, the product form answers the next order carries, in the shape of an order line's; null without `orders:read`, empty for none (`commerce/subscriptions-answers.md`, #23095).

## Whose right does a read ask?
- Architect (2027-01-01): every read of a subscription asks the application's owner for the right of the Subscriptions screen, as the moves do (`api-customer-subscriptions.md`): both routes here and the `GET`s under `/customers/{id}/subscriptions`. The key's own permission stays `customers:read`.
- `api_subscriptions_open_or_fail()` (`resources/customers.php`) asks it before any row is read. A new route calls it, or takes its row from `api_customer_subscription_row_or_fail()`; the test reads the routes from the route table.
- Events need nothing: only an administrator or a designer owns an event subscription, and both open the screen.

## Which rows does the user role (3) reach?
- `api_subscription_owner_filter($owner)`: '' below role 3, else `pg_contact_owner_sql($owner['id'], 'u.user_contact')`: the subscriptions of the customers in the owner's contact groups; an account that is no contact is outside; `GET /subscriptions/{id}` answers 404 outside, as the customers routes do.

## Tested?
- `tests/api_subscriptions_test.php`: the row rule, the filters, the customer fields and their nullability, the select, the routes. Not run against a database.
