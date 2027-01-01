---
name: erp-receipt-till-list
description: Record a Receipt / Record a Payment opened for an invoice lists only the tills the save would take, those kept in the invoice's currency; with none, one sentence names the way to open one (#21244)
---

## Which tills does the form list when it was opened for an invoice?
- Those the save would take: `erp_receipt_tills_offered()` (`includes/erp/cash.php`, pure) asks `erp_receipt_till_currency_refusal()` for each active till, under the condition `erp_post_receipt_check()` asks it. A till with a blank code is in the store's currency.
- With foreign currencies off every active till is listed: old versions wrote one fixed code on every till, so the code alone proves nothing. The save still refuses home money into a till that really holds another currency (`erp-foreign-till-switch-off.md`).
- With the switch on and a currency the ERP does not use, no till is listed: the save refuses that money into any till.
- The same holds for an order's refund whose currency the form fixes (`$preset_foreign`).
- Before, every active till was listed and the wrong one was refused only after the form was filled in.

## What stands there when no till fits?
- One sentence in place of the list, and Save is off (`erp_receipt_no_till_hint()`). The way is Open a Till with the currency already chosen (`add_erp_till.php?currency=EUR`), for who may open a till; anybody else reads who can (`erp-no-till-hint.md`).
- When the switch is off, or the ERP does not use the currency, a till in it cannot be opened: the way is Site Settings > Accounting > the currency card, linked only for a role that may open the settings.
- A shop without any till, whose invoice is in its own currency, reads the older sentence (`erp_no_till_hint()`).

## When is the list not cut?
- When the form was opened without an invoice: the currency is chosen on it, so every till stays and carries its currency in brackets. The save refuses a wrong pair as before.

Tests: `tests/erp_receipt_till_list_test.php`.

Related: docs/memory/erp/erp-receipt-foreign-invoice-switch-off.md, docs/memory/erp/erp-receipt-rate-and-invoice-lock.md
