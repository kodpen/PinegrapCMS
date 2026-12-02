---
name: bug-hunt-areas-store-currencies
description: The store currencies bug hunt (2026-12-02): Ecommerce › Currencies, the rate refresh, the currency writes and the visitor's currency choice on the site; what it fixed, what read clean, what was left
module: store_currencies
---

## Which area was hunted?
- All Currencies (`view_currencies.php`, `includes/fn/currency_list_edit.php`), Add/Edit Currency (`add_currency.php`, `edit_currency.php`, `includes/forms/currency_form.php`), Update Exchange Rates (`update_exchange_rates.php`), `includes/fn/store_currencies.php`, `includes/fn/currency_rates.php`.
- The API's currency writes (`includes/api/resources/store_currencies.php`) and the visitor's choice: `update_currency.php`, the pickers, `init.php`'s `VISITOR_CURRENCY_*`, `prepare_price_for_output()`.

## What did the hunt fix?
- In progress.
