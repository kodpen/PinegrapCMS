---
name: erp-auto-receipts
description: Automatic receipts by payment method, off by default: the switch and the till for each payment method and currency, their config_text rows, reader and writer, what is left out and why
---

## What is it?
- Owner (2026-12-24): a paid order's money goes into a till by payment method, by itself; off until somebody turns it on. Issue #19218.
- Built: the setting. Not yet: the receipt when an order is paid, and taking it back on a refund or cancel.

## Where is the card, and why does nobody see it yet?
- "Automatic receipts" on ERP Settings, for a role 3 user with that right (`erp-settings-cards.md`). Everybody else needs a row in Site Settings › Accounting, not built yet: it calls the same `erp_auto_receipts_fields()`, `_refusals()`, `_save()` and `_guide()`, and belongs to the step that writes the receipts.
- It is drawn and saved only while the constant `ERP_AUTO_RECEIPTS_WRITER` is defined (`erp_auto_receipts_ready()`). The file that writes the receipts defines it, so no shop can switch on something that does nothing.

## Where is it kept?
- Two `config_text` rows: `erp_auto_receipts` ('1' is on; missing or anything else is off) and `erp_auto_receipt_tills`, one JSON row: payment method, then currency code, to till id.
- One reader and one writer: `erp_auto_receipts_settings()`, `erp_auto_receipts_save()` in `includes/erp/auto_receipts.php`.

## Why method and currency?
- A till has one currency and a shop may sell in several (its markets). A till with a blank currency counts as the store's (`erp_transfer_till_currency()`).
- `erp_auto_receipt_till($method, $currency)` gives the till, or 0 with a reason: none named, taken off, deleted, or kept in another currency now. The card says which. A receipt is never in the wrong currency; a payment is never refused for it.
- An unusable till stays in the map, until another is chosen: made active again, it counts again.

## Which methods are listed?
- `pg_payment_method_values()`, so a module's provider shows by itself, and "Payment on delivery" beside "Bank transfer". An order stores both as `Offline Payment`; `erp_auto_receipt_method($payment_method, $on_account, $cod_on)` tells them apart by `pg_order_is_cod()`. Two entries, because one would change its meaning with the text message switch.
- A currency is listed for a method only when the method can charge it (`pg_payment_method_takes_currency_decide()`).

## What is left out, and why?
- A gift card or store credit: no money comes in when it is spent; `erp_settle_gift_card()` settles that part.
- The customer's account: the order is a debt, nobody has paid yet.
- A counter sale: the cashier picks the till and the receipt is written there (`includes/fn/local_order.php`).
- A marketplace order: its money comes with the marketplace's payout.

## What do a base currency move and the ERP's foreign currency switch do?
- The map holds currency codes and till ids, no amount: the move converts nothing in it. The move writes the old code on a till with a blank one, so an entry keeps its till; the new base's fields start empty.
- With foreign currencies off a market's currency is still listed, as its orders are charged in it.
- A currency without an active till has a line that says so instead of fields. A save keeps an entry that has no field on the screen (a market switched off).

## Which rules bind the receipt itself?
- Architect (2026-12-24): the guard is the payment, not the order's origin: a payment that already has a receipt gets none, and one reader answers that for all callers.
- It is for what the provider took, on the account the invoice would open or find (`erp_order_invoice_account_id()`), in the order's currency.
- A refund takes back its amount by a payment out of the same till; the receipt is never edited.
- Known: a provider's commission and its payout to the bank stay a transfer by hand.

## Can an application read or write it?
- No. The Site API has no route for the ERP's settings.

Tests: `tests/erp_auto_receipts_test.php`.

Related: docs/memory/erp/erp-settings-cards.md, docs/memory/erp/erp-awaiting-transfer-orders.md, docs/memory/erp/erp-till-inactive-payments.md
