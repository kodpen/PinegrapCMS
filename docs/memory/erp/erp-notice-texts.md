---
name: erp-notice-texts
description: ERP bell rows keep their own words as a key (walk-in sale, web store, why an order was not invoiced), so each reader reads them in their own language; adding a refusal reason
module: erp_notice_texts
---

## Why does a bell row hold {"key":"..."} in its title?
- A row is written once and read by people in other languages: at checkout the writer is the shopper. `lang()` at write time gave the store's staff "Money received: $50.00 from Perakende satış" (issue #17661).
- `erp_notice_key($key, $vars)` makes the stored text, `erp_notice_text($stored)` words it in the language of the request (`includes/fn/erp_notice_texts.php`, loaded by the bell without the ERP). `pg_notification_display()` calls it, so the bell, the device banner and the API's notifications say the same.
- Any text that is no key is printed as it is: an account's or marketplace account's name, a database error, rows stored before the keys.

## Which values are keys?
- `erp_money`: title `walk_in` when the receipt has no account.
- `erp_profit_loss`: order_total `web_store`, or `marketplace_account` with its id when the account is gone (`erp_alert_channel()`); an account that is there is stored by name.
- `erp_auto_invoice`: title, the reason with its values. Missing fields are stored by field name and dates as Y-m-d, so they are worded for the reader too; amounts are stored as written.
- The other ERP rows (`erp_overdue`, `erp_low_stock`, `erp_quote_expiry`) hold only numbers, ids and dates.

## How does a refusal's reason reach the bell?
- `erp_invoice_from_order()` and `erp_order_flow_run()` answer `error` (the sentence, for the order screen and the API) and `error_key` beside it; the invoice step of `erp_order_flow_state()` has `reason` and `reason_key`. Both come from one key, so the sentence stands once, in `erp_notice_sentence()`.
- `erp_auto_invoice_refused()` gives the key to the bell and the sentence, in the software language, to the site log.
- A sentence from a function without a key (`erp_next_number()`, `erp_db_error()`) is recognised by its wording with `erp_notice_key_of()`.
- Once per order and reason: `erp_alert_auto_invoice_refused()` compares the stored key, so two languages leave one row, and the sentence, for a row stored before the keys.

## What does a new reason need?
- A `case` in `erp_notice_sentence()` and `erp_notice_key('...')` where it is refused. The stored text fits 250 characters (`notifications.title` holds 256); a longer one falls back to its sentence, cut (`erp_notice_fit()`).
- Tests: `tests/erp_notice_texts_test.php`.

Related: docs/memory/erp/erp-alerts.md, docs/memory/erp/erp-auto-invoice.md
