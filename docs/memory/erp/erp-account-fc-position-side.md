---
name: erp-account-fc-position-side
description: An ERP account kept in another currency writes its own-currency position with its own side when it runs against the base balance, on the panel screens and in the reconciliation letter.
---

# Own-currency position of an ERP account

## Where is it shown?

Beside the base-currency balance of an account whose currency is not the base one, when exchange rates are on: the account drawer (`includes/erp/drawer.php`), the Accounts list (`erp_accounts.php`), the account screen (`edit_erp_account.php`) and the reconciliation screen (`erp_reconciliation.php`). All four write it with `erp_balance_fc_text($balance_fc, $balance_base, $currency)` in `includes/erp/money.php`.

## Why does it sometimes name a side?

The base balance is written unsigned with "owes you" / "you owe" beside it. The own-currency figure counts only the movements made in that currency, so it can run the other way: a lira payment on a euro account, or an exchange difference. Written unsigned it then read as running the base way. Now it is unsigned with no side when both run the same way, and adds "owes you" / "you owe" when they run opposite ways or the base balance is zero.

## What else changed with it?

The account and reconciliation screens no longer add the ISO code after the figure: `erp_money_out_currency()` already writes the symbol or the code, so a currency without a symbol showed its code twice.

## How does the reconciliation letter write it?

The letter speaks from the account's side, so it does not use the panel's "owes you" / "you owe". `erp_reconciliation_fc_sentence()` and `erp_reconciliation_fc_figure()` (`includes/erp/reconciliation.php`) share the same rule, `erp_balance_fc_names_side()` in `includes/erp/money.php`.

Same way: "In the currency of your account that is {amount}." and the bare amount in the balance box. Opposite way or zero base: "... that is a debit balance of {amount} in our favour." / "... a credit balance of {amount} in your favour.", and the box figure gets its own Debit / Credit caption.

Money of another currency on the account (`other`, exchange differences left out): the figure is not the base balance in another currency, so the sentence is "The movements made in the currency of your account, taken alone, show a debit balance of {amount} in our favour." / "... a credit balance of {amount} in your favour." Before, 550 USD owed after a dollar payment read "that is 1,000 EUR" (#19078).

The ISO code is no longer added after the amount, in these two places and in a movement's bracketed own-currency amount (it showed "250,00 EUR EUR"). Before, a credit of $25 with a €250 debit read as if the €250 were also in the account's favour.

## What does the file manager show for a sent letter?

The ERP folder's reconciliation rows show the base balance with "owes you" / "you owe" (`erp_files_letter_balance_label()` in `includes/erp/files.php`); before, the figure was unsigned. Pinned by `tests/erp_reconciliation_fc_side_test.php`.
