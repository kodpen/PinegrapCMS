---
name: erp-auto-receipts
description: Automatic receipts by payment method, off by default: the switch and the till for each payment method and currency, their config_text rows, reader and writer, what is left out and why
---

## What is it?
- Owner (2026-12-24): a paid order's money goes into a till by payment method, by itself; off until somebody turns it on. Issue #19218.
- The receipt itself: [[erp-auto-receipt-on-payment]]. Taking it back on a refund or cancel: [[erp-auto-receipt-taken-back]].

## Where is the card?
- Site Settings › Accounting, the "Automatic receipts" row (`#pgset-auto-receipts`), and ERP Settings for a role 3 user with that right (`erp-settings-cards.md`). Both call the same `erp_auto_receipts_fields()`, `_refusals()`, `_save()` and `_guide()`; `erp_auto_receipts_settings_url()` names the one the user may open.
- The row asks for attention while the switch is on with no till named, or with one that cannot be used any more.

## Where is it kept?
- Two `config_text` rows: `erp_auto_receipts` ('1' is on; missing or anything else is off) and `erp_auto_receipt_tills`, one JSON row: payment method, then currency code, to till id.
- One reader and one writer: `erp_auto_receipts_settings()`, `erp_auto_receipts_save()` in `includes/erp/auto_receipts.php`.

## Why method and currency?
- A till has one currency and a shop may sell in several (its markets). A till with a blank currency counts as the store's (`erp_transfer_till_currency()`).
- `erp_auto_receipt_till($method, $currency)` gives the till, or 0 with a reason: none named, taken off, deleted, or kept in another currency now. The card says which. A receipt is never in the wrong currency, a payment never refused for it.
- An unusable till stays in the map, until another is chosen: made active again, it counts again.

## Which methods are listed?
- `pg_payment_method_values()`, so a module's provider shows by itself, and "Payment on delivery" and "Payment on arrival" beside "Bank transfer". An order stores all three as `Offline Payment`; `erp_auto_receipt_method()` tells them apart by `pg_order_paid_on_arrival()`, then `pg_order_is_cod()`. Entries of their own, because one would change its meaning with the text message switch.
- "Payment on arrival" is a booking's deposit, paid at the counter. It went under "Bank transfer", so the counter's cash stood in the bank account (#22899). It stands folded while no service asks for a deposit.
- A currency is listed for a method only when the method can charge it.

## What is left out, and why?
- A gift card or store credit: no money comes in when it is spent (`erp_settle_gift_card()`).
- The customer's account: a debt, not paid yet.
- A counter sale: the cashier picks the till and the receipt is written there (`includes/fn/local_order.php`).
- A marketplace order: its money comes with the marketplace's payout.

## What do a base currency move and the ERP's foreign currency switch do?
- The map holds currency codes and till ids, no amount: the move converts nothing in it. The move writes the old code on a till with a blank one, so an entry keeps its till; the new base's fields start empty.
- With foreign currencies off a market's currency is still listed, as its orders are charged in it.
- A currency without an active till has a line that says so instead of fields. A save keeps an entry that has no field on the screen (a market switched off).

## Can an application read or write it?
- No: the Site API has no route for them.

Tests: `tests/erp_auto_receipts_test.php`.

Related: docs/memory/erp/erp-auto-receipt-on-payment.md, docs/memory/erp/erp-auto-receipt-taken-back.md, docs/memory/erp/erp-settings-cards.md, docs/memory/erp/erp-awaiting-transfer-orders.md, docs/memory/erp/erp-till-inactive-payments.md
