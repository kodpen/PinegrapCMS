---
name: erp-till-currency-switch-off
description: With foreign currencies switched off again, a till that holds euros still counts as euros for a transfer, cheque, receipt or expense; the fixed code of old versions still counts as home
module: order_payments_bulk
---

## What currency is a till in once foreign currencies are switched off?
- `erp_till_money_currency()` (`includes/erp/cash.php`): its stored code when one of its movements was booked in that code at a rate other than 1, else the store's. Old versions wrote one fixed code (`TRY`) on every till and booked every row at rate 1, so the stored code alone proves nothing.
- A foreign till with only an opening amount and no movement cannot be told from such an old one and counts as home.
- With the switch on it is the stored code, a blank one the store's.

## Which doors ask it?
- Transfer (screen and API), a cheque's making, bank step and bounce, a receipt or payment in home money, an expense's payment (`erp_expense_till_refusal()`, which takes the expense's rate too), and through the receipt check a bank statement line.
- Transfer shows "Amount that arrived" while any active till holds another currency, the switch on or off.
- An order's or invoice's own foreign money keeps comparing with the stored code (`erp-receipt-foreign-invoice-switch-off.md`).
- A cheque in another currency can still be collected into a bank of that currency and bounced; a new one is refused, as is passing one on.

## What went wrong before?
- With the switch off every till counted as home: 1,000.00 EUR moved to a dollar bank arrived as 1,000.00 USD, the right 1,190.00 was refused, a 537.20 EUR cheque was collected as 537.20 USD, and home receipts and expenses went through a euro bank. Its balance then added two currencies. (#22896)

Tests: `tests/erp_till_currency_switch_off_test.php`.
Related: docs/memory/erp/erp-transfer-two-currencies.md, docs/memory/erp/erp-receipt-till-list.md
