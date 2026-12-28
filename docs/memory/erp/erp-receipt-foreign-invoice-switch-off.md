---
name: erp-receipt-foreign-invoice-switch-off
description: A receipt against a foreign currency invoice while the ERP's foreign currency switch is off: in the invoice's currency at its rate, or refused, never the same number in the home currency (#18665)
---

## Why can a shop with the switch off hold a foreign invoice?
- An order's invoice is written in the currency the order was charged in whatever the switch says ([[erp-order-invoice-currency]]), and an invoice made while the switch was on stays as it is.

## What went wrong?
- The receipt was taken to be in the home currency and no currency was compared: 95.20 EUR (119.00 USD) closed with 95.20 USD, the account kept a debit of 23.80 nobody owed and the till was short. The same in a supplier payment, Allocate to open invoices, a bank statement line and the API (#18665).

## What does a receipt do now?
- The rule is the one of the switch on: the money that closes an invoice is in the invoice's currency, and its till or bank account is kept in that currency. Otherwise it is refused with the reason.
- With the switch off the one foreign currency a receipt may carry is that of the invoice it names; without a rate it takes the invoice's own (`erp_receipt_money()`, `includes/erp/cash.php`). A refund paid from an order's card takes that of the order's invoice (erp-order-refund-currency.md). A foreign currency without such an invoice is refused, where it was recorded as the home currency.
- Record a Receipt offers no currency choice: it names the invoice's currency beside the amount and sends it with the form. A shop without a till in it reads that one can be opened once foreign currencies are switched on. Opened from the invoice, the form lists only the tills it can go into (erp-receipt-till-list.md).
- The exchange difference follows its own setting (`erp_fx_auto_diff()`), not the switch, so the account ends at 0 to the cent.

## Which currency is a document counted in with the switch off?
- `erp_fx_money_currency()` (`includes/erp/fx.php`): its code, but a document booked at rate 1 is in the home currency. Old versions wrote `TRY` on every row whatever the store's currency was, and those must still be closed.

## What about invoices closed wrongly before?
- They are not corrected. No exchange difference is posted on an invoice that money of another currency closed: it would write the missing money off.
- The invoice list names them and says how one is put right by hand: [[erp-wrongly-closed-invoices]] (#18749).

Related: docs/memory/erp/erp-money-and-currency.md, docs/memory/erp/erp-receipt-rate-and-invoice-lock.md
