---
name: dealer-buys-hunt
description: Bug hunt of a dealer who buys at their own prices (2026-12-23, PR #18739): pages, cart, offers, markets, order and invoice; what was fixed, read clean and left
module: market_cart, local_order
---

## Where does a dealer meet their own price?
- A dealer is a member whose contact has an active ERP customer account with agreed terms, while Settings › Accounting › "Account prices in the store" is on (`erp/erp-account-prices.md`). The one rule is `erp_storefront_price()`: the lower of the agreed price and the campaign price.
- Pages that show a price read `get_discounted_product_prices()`; what is published to everyone reads `get_discounted_product_prices(false)`.

## What was fixed?
- In a market with its own currency the cart weighed the agreed price in the base currency against an offer's price in the market's: agreed 200.00 (100.00 EUR at 0.5) lost to an offer at 134.98 EUR, and the cart charged 134.98 where the product page showed 100.00. In a weaker currency a cheaper offer lost instead.
- `pg_market_cart_member_prices_for()` (`includes/fn/market_cart.php`) now converts `list` and `terms` with `price`; the terms become the converted price itself (`price`, or `discount_rate` 100 for a product that is free to the account, as a price of 0 means "none agreed").
- The counter sale (Create Order) charged the list price for a customer with agreed prices, while an invoice typed in the ERP filled in the agreed one: `counter-sale-base-currency.md`.

## What was walked and read clean?
- On a sandbox: listing, product page and search for a dealer, a plain member and a visitor (retail for the last two, the pages `no-store`); structured data retail for all; a visitor's full cart repriced at sign-in and emptied at sign-out; the setting switched off with a cart open (list price and a notice in the cart).
- A quantity break and an offer code on a product with an agreed 10%: the lowest of the three each time, never stacked; a code worth less than the agreed price changes nothing.
- A group's minimum order against the dealer's own subtotal, in the cart and at submit; an order on the account, its receipt, View Order, ordering it again and its ERP invoice (same unit price, the balance equals the order's total).
- In the code: wishlist, quick add, cross-sell, order form, feeds, price history, the reminder's link, the share card (it carries no price).

## What differs and is known?
- The order preview page charges the price it showed: a price list switched off while the page is open does not send the dealer back.
- A collection's product reference prints the product's own price before offers (`designer/collection-references.md`).
- A renewing subscription moves to the product's price after a notice (`subscriptions-price-notice.md`), the dealer's too.

## What was left?
- The custom layouts of the express order and order preview pages never offer "Put it on my account" (issue #18746).
- `POST /orders` charges the list price for a customer with agreed prices; a later step.

Tests: `tests/dealer_market_offer_test.php`, `tests/local_sale_agreed_price_test.php`, `tests/market_cart_test.php`.

Related: docs/memory/erp/erp-account-prices.md, docs/memory/commerce/market-cart.md, docs/memory/commerce/wholesale.md
