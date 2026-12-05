---
name: bug-hunt-areas-iyzico-driver
description: Bug hunt of the iyzico payment drivers (2026-12-05): Pay With Iyzico completing unpaid orders, nameless basket items, a protected currency without a rate; what read clean
---

## Which area and files?
- `includes/payments/iyzico.php`: the Iyzipay card (direct and 3-D Secure start and return, instalments, protected currency), Pay With Iyzico (start and return), refund, cancel, void, the stored-card renewals, the instalment table; with what `submit_order.php` passes in (`$products`, `pg_payment_order_ship_to()`).
- Earlier hunts not repeated: `bug-hunt-areas-payment-gateways-callbacks.md`, `-payment-local-methods.md`, `-payment-order-currency.md`.

## What was fixed?
- The Pay With Iyzico return took iyzico's request `status` as the payment's: a card refused on iyzico's page (`paymentStatus` FAILURE) or an unfinished 3-D Secure completed the order as paid. It now needs `paymentStatus` SUCCESS and reads `fraudStatus` like the card (`commerce/payment-pay-with-iyzico-return.md`).
- A product with an empty short description, or a deleted product's line, gave iyzico a basket item with no name or id: both drivers' payments could not start. The SKU, then the order item id, stand in (`commerce/payment-iyzico-basket.md`).
- A protected currency without an exchange rate sent 0.00 prices; the card's start now stops before iyzico and logs the cause (`commerce/payment-driver-iyzico.md`).

## What read clean?
- The 3-D Secure return's order, claim, status, amount and tolerance checks; the direct payment's fraud and refusal sentences; the instalment limit and the unquoted count; the instalment charge settling; the fee from each answer; the refund's unclear answers; the card refund under a protected currency; renewals (rate guard, replaced card, refusals); the market currency settings; the instalment table.

## What was left, and why?
- The locale sent is the shop's language upper-cased (DE, FR…); iyzico documents only TR and EN. Unverified without a sandbox, so no change.
- A cancel (`pg_payment_iyzico_cancel_with()`) that timed out is a plain failure, not unclear: only `pg_return_refund()` honours unclear (`commerce/payment-unclear-answers.md`), and iyzico refuses a second cancel or a refund of a cancelled payment, so no money moves twice.
- A cart whose charged subtotal is 0 with a total above 0 sends price 0.00, which iyzico refuses. The cart refuses free items shipped alone, so no path to it was found.
- A ship-to row with an empty name or address is sent as spaces instead of the billing address. Recipients need an address at checkout, so not reached.

## What was not run?
- No iyzico sandbox, no database, no browser: the stand-in HTTP client of `tests/payment_iyzico_test.php`.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/commerce/payment-driver-iyzico.md
