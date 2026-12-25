---
name: api-storefront-customer-addresses-returns
description: A signed-in shopper's address book and return requests over the storefront API (/storefront/customer/addresses, /orders/{number}/returns): whose rows, the website's writers, the shared limit
---

## Which routes change a shopper's addresses and ask for a return?
- Addresses: GET and POST `/storefront/customer/addresses`, POST `/storefront/customer/addresses/{id}`, POST `/storefront/customer/addresses/{id}/delete`.
- Returns: POST `/storefront/customer/orders/{number}/returns`.
- Each answers for the shopper of the customer token alone (`api_storefront_customer()`); no parameter names a person. An address or an order that is not the shopper's own answers the same 404 `not_found` as one nobody has.

## Who writes?
- The website's own writers: the address book screen and `order_return.php` call the same functions, so a rule changed for one door holds for both.
- The hourly limit of return moves is one allowance per customer for the website and the API together.

Related: docs/memory/api/api-storefront-customer-account.md, docs/memory/commerce/order-returns-customer.md, docs/memory/commerce/address-book-save.md
