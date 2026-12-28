---
name: erp-transfer-blank-till-currency
description: A transfer counts a till with no currency stored as the store's currency and still compares the two tills' currencies (erp_transfer_till_currency()).
---

## What does a transfer do with a till that has no currency?

With foreign currency on, `erp_transfer_money()` (asked by `erp_post_transfer()` and the API) reads each till's currency through `erp_transfer_till_currency()`: a blank or spaces-only `erp_cash_accounts.currency` counts as the store's base currency. Both tills are then compared: two currencies ask for what arrived too (`erp-transfer-two-currencies.md`).

## Why?

Tills made before foreign currency kept a blank default. The check used to skip a blank side, so a transfer from a blank till to a USD till was written in the store's currency into the USD till, and the USD till's balance mixed two currencies.

## Is this the same rule elsewhere?

Yes. An expense payment (`erp_expense_till_row_refusal()`, #16621), a receipt or payment (`erp_receipt_till_currency_refusal()`, asked by `erp_post_receipt_check()` since the receipts hunt), the API transfer (`erp_api_cash_till_currency()`), the cheque bank step (`erp_cheque_bank_till_id_refusal()`) and bank import (`erp_bank_line_currency()`) already read a blank till as the base currency.

With foreign currency off a till counts as home unless it really holds another currency (`erp-till-currency-switch-off.md`).

## Is a blank till in the base-currency totals?

Yes. The ERP dashboard's cash total (`erp_aging_cash_total()`, also behind the dashboard API and the cash forecast) and the cash flow report's `in_base` (`erp_cashflow_tills()`) ask `erp_till_in_base()`: a blank till is added in, a till in another currency stays out (#16620, `tests/erp_cash_total_blank_till_test.php`).

## How is it tested?

`tests/erp_transfer_blank_currency_test.php`.
