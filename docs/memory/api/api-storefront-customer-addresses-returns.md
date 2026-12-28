---
name: api-storefront-customer-addresses-returns
description: A signed-in shopper's address book and return requests over the storefront API (/storefront/customer/addresses, /orders/{number}/returns): whose rows, the website's writers, the shared limit
module: address_book, return_customer
---

## Which routes change a shopper's addresses and ask for a return?
- Addresses: GET and POST `/storefront/customer/addresses`, POST (also PATCH) `…/addresses/{id}`, POST `…/addresses/{id}/delete`.
- Returns: POST `/storefront/customer/orders/{number}/returns`, and `…/returns/{id}/withdraw` and `…/returns/{id}/shipped` (optional `tracking_number`).
- Handlers and schemas: `includes/api/resources/storefront_addresses_returns.php`; rows in `includes/api/storefront.php`.
- Each answers for the shopper of the customer token alone (`api_storefront_customer()`); no parameter names a person. An address or an order that is not the shopper's own (another member's, a guest's with the same e-mail, a cart) answers the same 404 `not_found` as one nobody has, and that comes before every other refusal.

## Who writes?
- Address book: `includes/fn/address_book.php`, `pg_address_book_check()`, `_save()`, `_delete()`, also called by `update_address_book.php` and `remove_recipient.php`.
- Returns: `includes/fn/return_customer.php`, `pg_return_customer_request()` (row, mail, bell, log line; the same request within a minute only the first time) and `pg_return_customer_move()`, also called by `order_return.php`.
- The hourly limit (`PG_RETURN_CUSTOMER_ACTIONS`, 10) is one count per customer for the website and the API. Over it: 429 with Retry-After. A dry run counts nothing and is refused when the call would be.

## What does an address change check?
- Only the fields sent are written, but a new `country` is judged with the stored state and zip code: 422 names `state` and `zip` when the new country asks for them.
- `state` is a code or a name of the country's states and is kept as the code, since taxes and shipping zones compare codes: `api_storefront_state_kept()`, also for the profile. 422 `state` for one the store does not list; any text where it lists none. A state on no list from before blocks no other change. A new country judges the stored state too (#22535).
- Unknown fields and values the schema refuses are told first, all together; the form's rules (required, state, zip, a name already used) next, all together. Nothing is written in either case.
- Blanks around a value are cut, as the website's form does.
- `address_type` is optional here; the website's page has a switch that requires it.

## What happens to a subscription delivered to the address?
- `subscriptions` lists the names of those that use the entry. A change reaches them because they point at the entry; after a delete they go back to their first order's address, as on the website (`subscriptions-address-my-account.md`). The delete's answer and its dry run name them.

## How does a shopper know what can be returned?
- The order answer has `return_options`: null while the switch `customer_returns` is off, else `open`, `reasons` (code, label, `note_required`) and `shipments` with `until`, who pays the way back and per line `quantity`, `returnable`, `sent` (null when not known) and `pieces`.
- `returns` lists every request, also while the switch is off, with the status the customer reads, `can_withdraw`, `can_mark_sent` and `label_url` (opens only for the customer signed in on the website).
- Both are built key by key from `pg_return_customer_view()`, so a staff note never reaches a shopper by itself.

## Which refusals?
- 409 `returns_off` (switch), 409 `return_period_ended`, 422 `validation_failed` (more than is left, another order's line, unknown reason), 404 for a return of another order, 409 `return_not_movable` (the shop answered meanwhile).
- The first request answers 201, the same one again 200 with the first return.

## Tests?
- `tests/api_storefront_addresses_returns_test.php`, `tests/address_book_writer_test.php` (what the website's forms write).

Related: docs/memory/api/api-storefront-customer-account.md, docs/memory/commerce/order-returns-customer.md, docs/memory/commerce/address-book-save.md
