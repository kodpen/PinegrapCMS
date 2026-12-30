---
name: api-storefront-checkout-totals
description: What a storefront API checkout will charge (totals beside cart_totals) and the ways to pay it lists: which functions make the figures, store credit, gift cards, minimum order, documents
---

## Which amounts does the checkout answer?
- `totals`, what the website's checkout charges today for the same order, beside `cart_totals`, which keeps its name and meaning (`api-storefront-checkout.md`). It is null until `missing` is empty: only then does the sum exist.
- `total` is for every way to pay but a card; `total_with_card` adds the card surcharge. `gift_card` is what applied gift cards and store credit pay together. A subscription that starts later is in neither.
- `payment_required` false: nothing is due and nothing starts later.

## Which code makes them?
- `pg_express_order_items_totals()` (`includes/fn/widgets_cart.php`), which the express order page's own tax action (`eo_tax_totals`) calls too; no arithmetic in the API. Before it: the cart's refresh, `pg_credit_checkout_sync()`, `pg_order_gift_cards_refresh()`, `pg_vat_order_recheck()`, `pg_checkout_exempt_settle()`, `pg_checkout_exempt_open()`, `pg_express_order_tax_pass()`.
- The tax pass runs only when nothing is missing: a recipient without an address would be taxed 0 and `cart_totals` lose its estimate.
- Held against the website: 28 orders placed there from API carts were charged the API's figures to the cent (discount, gift card, store credit, surcharge, exemption, second currency, tax in the prices, subscription) (confirmed 1, 2026-12-27).

## Who is the buyer for these rules?
- `pg_credit_checkout_user()`, `pg_minimum_order_customer()` and `pg_checkout_exempt_contact()` ask `pg_buyer()` first, so a named shopper gets their own credit, minimum and certificate, and a guest none.
- An order below the customer's minimum: a message of type `error`, code `minimum_order`.

## And store credit?
- Used unless the call says `use_store_credit=false`, which is kept for no later call: the website keeps that choice in the visit too. The confirm takes it again.

## And gift cards?
- Their balances are read again before each total; one that is gone, empty or expired is taken off with a `warning`, code `gift_card_removed` (`includes/fn/order_gift_cards.php`). A Givex card's balance is not asked of its service.

## Which ways to pay are listed? (`storefront_checkout_pay.php`)
- `pg_payment_checkout_methods()` less what would pass a card number through the application: a card only with the service's own fields (`card_fields`), where the shop's card gateway is Stripe with its keys stored, a method whose driver can `authorize` (`redirect`), offline payment. A service must also stand in `api_storefront_payment_services()`, empty today, so neither `card_fields` nor `redirect` is listed ([[api-storefront-payment-services]]).
- What only the website can take is listed with `kind` `website` and a `message`: "Put it on my account" for a customer, offline payment where the shop texts a code for cash on delivery.
- Offline payment "only on specific orders" asks the order's own flag: a call has no page whose switch could allow it.

## Which documents?
- `GET /storefront/checkout/documents`: `pg_legal_documents_for_order()` with the charged total, which each row names, so the confirm can hold the acceptance against it; and the KVKK notice's address and consent sentence. Nothing is accepted or stored. 409 `checkout_incomplete` before the sum exists.

## Tests?
- `tests/api_storefront_checkout_pay_test.php`, `api_storefront_checkout_test.php`.

Related: docs/memory/api/api-storefront-checkout.md, docs/memory/api/api-storefront-checkout-tax.md, docs/memory/commerce/eu-vat-checkout.md
