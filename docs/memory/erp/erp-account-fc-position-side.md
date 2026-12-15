---
name: erp-account-fc-position-side
description: An ERP account kept in another currency writes its own-currency position with erp_balance_fc_text(), which names its own side when it runs against the base balance.
---

# Own-currency position of an ERP account

## Where is it shown?

Beside the base-currency balance of an account whose currency is not the base one, when exchange rates are on: the account drawer (`includes/erp/drawer.php`), the Accounts list (`erp_accounts.php`), the account screen (`edit_erp_account.php`) and the reconciliation screen (`erp_reconciliation.php`). All four write it with `erp_balance_fc_text($balance_fc, $balance_base, $currency)` in `includes/erp/money.php`.

## Why does it sometimes name a side?

The base balance is written unsigned with "owes you" / "you owe" beside it. The own-currency figure counts only the movements made in that currency, so it can run the other way: a lira payment on a euro account, or an exchange difference. Written unsigned it then read as running the base way. Now it is unsigned with no side when both run the same way, and adds "owes you" / "you owe" when they run opposite ways or the base balance is zero.

## What else changed with it?

The account and reconciliation screens no longer add the ISO code after the figure: `erp_money_out_currency()` already writes the symbol or the code, so a currency without a symbol showed its code twice.

## What is left as it was?

The reconciliation letter (`includes/erp/reconciliation.php`, "In the currency of your account that is …") still writes the unsigned figure; it is a document sent to the account, and its wording is a separate change.
