---
name: currency-sign-spanish-country
description: A Spanish-speaking shop in the Americas has its currency sign before the figure ($129.00), Spain after it (129,00 €): which countries, where the rule stands, when it is asked
module: order_currency, ecommerce
---

## Where does the sign stand on a Spanish site?
- By the store's country, as the separators do ([[page-language-figures]]): `pg_money_sign_for_country($language, $pattern, $country)` (`includes/fn/order_currency.php`), from Unicode CLDR 49.1's Spanish locales.
- `-¤1`: Mexico, Guatemala, Honduras, El Salvador, Nicaragua, Costa Rica, Panama, Cuba, the Dominican Republic, Puerto Rico, the US, Venezuela, Ecuador, Bolivia, Chile. `-¤ 1`: Peru, Argentina, Colombia, Uruguay, Paraguay. Every other country: the language's own, `-1 ¤`.
- Before (PR #22473) a new shop in Mexico wrote 129.00 $ on its pages, its checkout and its receipts.

## When is the country asked?
- `pg_money_sign_pattern()` asks it only for the panel's own Spanish with no translation active. A page translated into Spanish keeps the language's pattern: its figures have the language's separators too.
- The setting "Currency sign" (before, after) comes over it as over any language's.
- The country is `pg_number_store_country()`, the one the country list opens with; '' before the site has tables. It reads with `db_q()`: the installer prints figures while the tables are being loaded, and `db_value()` ended the request there, so a Spanish site stopped at "Loaded the content of the database".

## What holds it?
- `tests/currency_sign_by_language_test.php`, `tests/number_store_country_install_test.php`.

Related: [[currency-sign-by-language]], [[page-language-figures]]
