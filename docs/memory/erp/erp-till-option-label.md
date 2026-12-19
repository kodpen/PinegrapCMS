---
name: erp-till-option-label
description: How a till picker labels a till, and why a till with no stored currency reads as the store currency instead of "Name ()"
---

## How is a till named in a till picker?

Every till picker builds the option text with `erp_till_option_label($name, $stored, $base, $show_currency)` in `includes/erp/cash.php`: the name, and in brackets the currency the till holds. A blank or spaces-only `erp_cash_accounts.currency` is the store currency, read through `erp_transfer_till_currency()`, the same rule the save checks use. The caller escapes the result with `h()`.

## Which screens use it, and when do they show the currency?

Record a Receipt, Add Expense, Transfer and the pay form of an expense (`edit_erp_expense.php`) show the currency only while foreign currency is on. The cheque screen's bank till, the cheque list's till and Bank Statements always show it, as they did before. The till list (`erp_cash.php`) shows the same read currency in its Currency column and formats the balance in it.

## Why?

Tills made before foreign currency kept a blank currency, and the pickers glued the raw column to the name, so they read "Old till ()" while the refusal on save said the till was kept in the store currency (PR #16562). Fixed for issue #16604.

## What is still read from the raw column?

The cash total on the dashboard (`erp_aging_cash_total()`) and the expense pay check (`erp_expense_till_row_refusal()`, and the expense pay form's till filter that mirrors it) still treat a blank till as having no currency.

## How is it tested?

`tests/erp_till_option_label_test.php` checks the helper and that each picker file calls it.
