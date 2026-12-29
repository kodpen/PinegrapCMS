---
name: site-log-money-sign
description: How a Site Log line writes an amount: pg_order_log_money() (minor units, base currency) or another plain-text printer, never prepare_amount(); the packages text kept on an address; the guard test
module: ecommerce
---

## How does a Site Log line write an amount?
- Plain text, as the log escapes what it shows: `pg_order_log_money($cents)` for the base currency, `pg_order_money($order, $cents)` for an order's own currency, `erp_money_out_currency()` in the ERP, `pg_payment_decimal()` with the code for a payment service.
- `pg_order_log_money()` takes minor units and decodes the stored sign itself, so its answer needs no second decoding. Its figures are the panel's; the other printers need `pg_staff_lang()` round them (docs/memory/core/log-line-language.md).
- Never `prepare_amount()`, `pg_format_money()` with a stored symbol, `pg_visitor_money()` or `prepare_price_for_output()`: they return HTML and the reader sees `&#8378;50,00`.

## Which lines were wrong?
- #21659: in `submit_order.php` "… the new total … was greater than the old total …" and "… below the minimum order value …", in `shipping.php` "Real-time shipping rate calculation: total rate …". Reading every other log line that names money (shop, ERP, gift cards, subscriptions, payments, API) found none (2026-12-26).
- The old total of the first line is the figure the form posted, in major units with or without commas; it is turned into minor units for the line.

## What else took the same money?
- `ship_tos.packages`, the packages of an address with a live rate ("Box (₺50,00, …)"): plain text as well, for View Order and the printed order escape it. A text stored before #21659 keeps the code.

## What holds it?
- `tests/site_log_money_sign_test.php`: the three lines and the packages text run with lira, euro, yen and `$`, and no `log_activity()` or `pg_log_lang()` call in the product names an HTML money printer.

Related: docs/memory/core/currency-symbol-as-text.md, docs/memory/commerce/order-cancel-gift-cards.md
