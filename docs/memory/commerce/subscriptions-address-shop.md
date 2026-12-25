---
name: subscriptions-address-shop
description: The delivery address of a subscription on the panel's Subscriptions screen and over the Site API: the "Change address" dialog, the addresses route, the move with dry_run, who reads it
module: subscription_address_shop
---

## What does the Subscriptions screen show?
- A subscription's page has the fact "Delivery address": the address on one line and where it comes from (first order, or chosen from the address book). The list has the column too, hidden at first; an Excel export can carry it.
- None for a digital product, one collected at a pickup location, a cancelled or ended one: nothing more is sent (`pg_subscription_rows_addresses_of()`, the rule of My Account).
- Two warnings under it: the chosen entry is gone, so the first order's address holds again; no shipping method carries the product to the chosen address any more. In the second case the renewal is still charged and its order has no shipping method (`subscriptions-delivery-address.md`). No mail or bell tells it: it is seen by who opens the page.

## How does staff change it?
- "Change address" in the toolbar opens a dialog of choice cards: the first order's address, then every entry of the customer's address book. One that cannot be chosen is there with its reason, and each says what it does to the amount before saving.
- `view_subscriptions.php`, `action=address`, `entry_id`: behind the screen's store right and the form token; `pg_subscription_address_shop_change()` writes through `pg_subscription_address_set()`. The history names the staff member, never the address.
- The amounts and the choices are one function for My Account, the panel and the API: `pg_subscription_address_options()`; after a save `pg_subscription_address_set_change()`.

## What does the Site API give?
- `Subscription.delivery_address` (`SubscriptionAddress`: source, address_book_id with 0 for the first order's, fell_back, name, recipient, address) on every route that answers the object, and in Pinegrap AI's `read_record`. A page of rows costs three queries (`pg_subscription_rows_addresses()`).
- `POST /customers/{id}/subscriptions/{subscription_id}/address` with `address_book_id` (0 takes the choice back), `customers:write` like the other moves, `dry_run`; it answers `SubscriptionAddressChange`. No webhook; not marked `moves_money`: a new amount is only told, and charged from the notice's date.
- Every entry that cannot be chosen (gone, another customer's, incomplete, not delivered to) is one 422 in the same words. A subscription nothing is sent for is a 409 before the entry is looked at.
- `GET …/addresses`: the entries it can be sent to, with number, label, name, lines, city, state, postcode and country, nothing else.

## Who reads an address?
- The current one is order data: null unless the key also holds `orders:read` (`api/api-subscriptions-list.md`).
- Architect (2026-12-24): a customer's address book is read under `customers:addresses`, a permission of its own that a shop gives knowingly; any later route that lists saved addresses asks for the same one. It stands in the write half of its group, so no set of reads brings it.
- It is handed on by who has the store's and the contacts right. Without it a person finds the numbers in the dialog of the Subscriptions screen; the refusals say so.
- Pinegrap AI: record kind `subscription_address` under the same permission; without it the card "Permission needed" (`workspace/assistant-permission-tools.md`). It has no subscription move; the register says so (`ws_ai_parity_writes()`, owed).

## Which e-mail address is shown?
- `pg_subscription_customer_email_sql()`: the account's current one, else the first order's, on the screen, in the API and in the assistant's search. Before, the first order's stood there although receipts go to the current one.

Tests: `tests/subscription_address_shop_test.php`.

Related: docs/memory/commerce/subscriptions-delivery-address.md, docs/memory/commerce/subscriptions-address-my-account.md, docs/memory/api/api-customer-subscriptions.md
