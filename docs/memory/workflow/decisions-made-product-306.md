---
name: decisions-made-product-306
description: Decisions made, product part 306 (2026-12-23, architect): old bank transfer orders are never cancelled as unpaid, a receipt against a foreign currency invoice, a fee asked before a base currency move
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-305.md`.

## Which bank transfer orders does "cancel unpaid orders after N days" never touch? (architect, 2026-12-23)
- An order placed before the shop's bound. `orders.paid_at` exists since 2026.4.4 and no migration fills it for older orders: there 0 means "not known", not "unpaid". The sweep read it as unpaid and cancelled paid orders of an upgraded shop (seen on a test site).
- The bound is found once, at the sweep's first run with the rule, and kept in a `config_text` row: the smallest `paid_at` above 0, marketplace orders left out; when there is none, that moment. It is not worked out each run: the column has no index.
- An order placed before the bound that is truly unpaid is cancelled by hand.
- No cancellation is undone. When the sweep had cancelled orders placed before the bound, the shop gets one notification: how many, between which days.
- Not chosen: cancelling only orders whose days ran out in the last 30 days. A shop that switches the setting on within a month of its upgrade would still lose paid orders.
- Left, a fault of its own: the same old orders read "Awaiting Payment" (`pg_order_awaiting_payment()`); its fix uses the same kept bound.

## With the ERP's foreign currency switch off, how is an invoice in another currency collected? (architect, 2026-12-23)
- In the invoice's currency, into a till or bank account kept in that currency; with none the receipt is refused and the sentence names the way (switch foreign currencies on, open such a till). It is the rule the switch-on case had (#18692, issue #18665); before, 95.20 EUR was closed by 95.20 of the store's currency.
- Not wanted: a till in the store's currency closing such an invoice at its worth. It is a new behaviour and nobody asked for it.
- Invoices closed wrongly before are not corrected: that would write the missing money off. A warning line above the ERP invoice list, shown only while there are such invoices, links to them and says the correction by hand: cancel the receipt, record it in the invoice's currency. No new screen. Old rows written as `TRY` at rate 1 are not counted.

## What is asked for a form's fee or a booking's deposit opened before a base currency move? (architect, 2026-12-23)
- The fee today, worked out again before the payment is asked, never the old figure in the new base. The rule: `commerce/base-currency-move-sale-held.md`.
- Not chosen: the step made invalid in every case, the visitor filling the form again.
