---
name: currency-names-display
description: Stored currency names shown through pg_currency_label() in the panel language; the currency list's rate with the panel's separators (#4430)
module: ecommerce
---

## How is a stored currency named on screen?
- `pg_currency_label($name)` (`includes/fn/ecommerce.php`): the six English names the starter data stores ("US Dollar", "British pound", "Canadian dollar", "Euro", "Japanese yen", "Australian dollar"; the Turkish starter data stores the four middle ones in English too) go through `lang()` as literal keys, so `check_lang.php` sees them; any other name, one the site owner wrote ("US Dolar", "TR Lirası", "Bitcoin"), is printed as written. A name is not passed to `lang()` as a variable, so an owner's own text is never swapped for a key that happens to match it.
- Used by the currency list (`view_currencies.php`), the dashboard card "Current Site Exchange Rates" (`includes/dashboard/widgets/widget_16.php`), the panel currency select of `includes/fn/forms.php` and the iyzico and ERP exchange-rate selects of the settings screen (`includes/settings/prep.php`).
- An order's or a visitor's currency (View Order, Print Order, the visitor screen, the currency groups of the order and visitor reports): `pg_currency_name_and_code(get_currency_name_from_code($code), $code)` (`includes/fn/forms.php`), "Euro (EUR)", or the code alone for a currency the store does not list (a marketplace order in USD, a deleted currency). Before, that read the missing row as an array: a PHP warning and " (USD)".
- Also the ERP currency select of the invoice, receipt, expense and account forms (`erp_fx_currency_options()`, `includes/erp/fx.php`) and the order report's currency filter (`view_order_report.php`); before #4698 (PR #4778) both printed the stored English name.

## Where on the site? (PR #12920)
- Every currency picker of the site: the classic one (`includes/fn/forms.php`), the custom layouts' (`get_catalog.php`, `get_catalog_detail.php`, `get_shopping_cart.php`, `get_order_preview.php`, `get_order_form.php`, `get_express_order.php`, `get_shipping_method.php`, `get_order_receipt.php`, `get_view_order_screen_content.php`) and the widgets' (`_pg_cart_currency_selector()`, `pg_sw_currency_picker()`).
- The note under a converted total ("…exchange rate to {name}…") names the base through `pg_base_currency_label()` (a store with no base row: "US Dollar", labelled). The order list's filter (`get_currency_options()`) and the visitor report's filter too.
- Before, a Turkish site read "US Dollar (USD)" in a layout's picker and "ABD Doları (USD)" in the classic one.

## How is the rate written in the currency list?
- `pg_format_number($rate, pg_store_currency_rate_shown_decimals($rate))`, as the dashboard card (widget 16) writes it: five decimals, up to eight when the figures past the fifth are not zeros ("0,01495", "0,0000363" in Turkish). Before (#4430) the list printed the stored decimal "0.01495".
- The reverse rate under it ("1 USD = 6,4620 TRY") has four decimals, or four significant figures for a smaller figure (`pg_currency_list_inverse_decimals()`): "1 VND = 0,00004000 USD". With four fixed decimals a rate above 10,000 read 0,0000 (PR #12920). The dashboard's Exchange rates card and widget 16 write one unit in the base the same way (2026-12-18 hunt); before, VND on a USD store read 0.0000 $.

## What is not changed?
- The stored names and rates. Running sites keep their rows; a name is edited in Settings > E-Commerce > Currencies.

Related: docs/memory/commerce/country-names-display.md
