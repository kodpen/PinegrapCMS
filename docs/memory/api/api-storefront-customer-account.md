---
name: api-storefront-customer-account
description: A signed-in shopper's profile and orders over the storefront API (GET/PATCH /storefront/customer, /orders, /orders/{number}): whose orders, what an answer leaves out, the shared profile writer
module: member_profile
---

## Which routes read a shopper's own data?
- `storefront.customer.me` (GET `/storefront/customer`), `.update` (POST, also PATCH, same path), `.orders` (GET `/storefront/customer/orders`), `.order` (GET `/storefront/customer/orders/{number}`): `includes/api/resources/storefront_account.php`.
- Every one is `'customer_token' => true` and reads who the shopper is from `api_storefront_customer()` alone. No parameter names a person. None is an MCP tool.

## Whose orders are listed?
- Those the website's order history lists, through one condition: `pg_order_history_sql($user_id)` (`includes/fn/order_completion.php`), used by the designed My Account and by the API. The classic page (`get_my_account.php`) reads the same orders in two lists, placed and cancelled; a site's own page layout may draw only one of them. It is `pg_order_rights_orders_sql()` (site orders of the account, counter sales of its contact) and the statuses complete, exported, cancelled.
- A guest's order is not in it, even with the same e-mail address: the website does not show it there either.
- `{number}` is looked for under the same condition. An order of someone else, a cart and a number nobody has answer the same 404 `not_found`.
- 20 orders a page, 50 at most, newest first, with a cursor.

## What does an order answer hold?
- `StorefrontOrderListItem` and `StorefrontOrder` are built key by key from the panel's order (`api_order_full()`), never by taking keys away: a field added to `Order` does not reach a shopper by itself.
- `state` is the sentence the website prints and its stage (`pg_order_customer_state_of()`), `note` is `pg_order_note()`, `withdrawal` is `pg_legal_withdrawal_of_order()`: `deadline`, `estimated`, `open`, or null.
- `payment.amount_due`: what the customer still has to pay, 0 for nothing, null where the state of the payment is not known. An exchange order's is its difference alone, and its `payment.paid_at` is null until that is paid (`commerce/order-exchange-rest-told.md`).
- Left out: contact and member ids, change dates, the payment provider, tax-number check results, stock and marketplace notes, carrier labels, a line's catalogue name, and a recipient whose address was never finished.
- A shipment tells `estimated_arrival` until the parcel is delivered and `delivered_on` after it, by the website's own reading; null while goods are on back order (`commerce/back-order-no-estimate.md`).
- `sku` is what the line stored as the product's name (the panel's code), `name` the title the website prints.
- Money is integer minor units with `currency`, dates are ISO 8601 beside `_unix`, as in `Order`.

## Who writes the profile?
- `includes/fn/member_profile.php`: `pg_member_profile_check()` marks the form, `pg_member_profile_save()` writes the contact (or creates one for an account without) and the account's time zone, with the audit lines. `my_account_profile.php` and the API both call them; each keeps its own answer and log line.
- Only the fields sent are changed. First and last name cannot be emptied. Nothing sent: 422 `validation_failed`.
- `country` is a code of the shop's `countries`, as the website's list offers it. The tax fields follow the same rule as on the website's form.
- `state` is kept as the code of a listed state, as in the address book (`api-storefront-customer-addresses-returns.md`).
- The e-mail address is not changed here: that needs the confirmation round trip in a browser.

## Tests?
- `tests/api_storefront_account_test.php`, `tests/member_profile_test.php`.

Addresses and returns: docs/memory/api/api-storefront-customer-addresses-returns.md; proofs of an order's lines: docs/memory/commerce/order-line-proofs-storefront.md

Related: docs/memory/api/api-storefront-customer-token.md, docs/memory/plans/storefront-api-routes-customer.md
