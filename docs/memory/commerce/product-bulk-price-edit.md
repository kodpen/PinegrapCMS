---
name: product-bulk-price-edit
description: Bulk price change (edit_products.php, pg_bulk_price_change(), and the Catalog Manager's): a value above zero, a decrease never ends at or below zero, an increase never lowers; no negative price
---

## How does a bulk edit change a price?
- Products › select › Edit, "Change price": `1` decrease by an amount, `2` increase by an amount (typed in the currency, read into minor units), `3` decrease by a percentage, `4` increase by a percentage.
- The value must be a number above zero, as in the Catalog Manager's bulk price change: an empty, non-numeric, zero or negative value gives "Enter an amount for the price change." (`add_error()`, so a tax rate error beside it stays) and no price is touched (#1296).
- Each product's price is `pg_bulk_price_change($price, $method, $value)` (`includes/fn/ecommerce.php`): `['price' => new or old, 'refused' => bool]`. The decrease methods refuse any result at or below zero, a free or negative price included; the increase methods refuse one only when it lowers the price. A refused product keeps its price and is counted in "{var:1} product(s) were not changed because their price would fall to zero or below.".
- The method labels come from `pg_product_mass_price_method_options()` (`includes/fn/product_list.php`): the sample amount is `pg_format_money(30, BASE_CURRENCY_SYMBOL)` and the percent `lang('{var:1}%')`: "+ ₺30,00" and "+ %30" in Turkish.
- A percentage takes the exact product, `pg_percent_off()` (offer-percent-rounding.md, #8560), whole in yen (typed-whole-amounts.md); past `PG_PRODUCT_PRICE_MAX` is refused (product-price-bound-and-export.md).

## And the Catalog Manager's bulk price change?
- `includes/explorer/handle_products_bulk.php` (`price_method` increase, decrease, increase_percent, decrease_percent): `pg_explorer_bulk_price_value()` refuses a value that is empty, non-numeric or at or below zero up front, and the handler skips every product whose result is at or below zero. Both screens take the same values; on a price already below zero the Catalog Manager skips an increase that the bulk edit writes.
- Its result and Site Log line say "price raised by 12.5%" (`pg_products_mass_price_note()`) and count the changed products with a fixed market price, which no bulk change moves. Modify Selected says both too, the count as a warning (#18639).

## How does the Catalog Manager read a typed amount?
- The bulk increase/decrease by amount and the quick price box (`pg_explorer_catalog_quick_price()`, `includes/explorer/handle_catalog_edit.php`) read the text through `pg_normalize_amount()`, like the product screen (ui/money-field-input-mask.md): `1.250,00` and `1,250.00` are 1250, and a single separator with three digits after it is read by the panel language, so `1.250` on a Turkish panel is 1250. A third decimal other than 0 is refused (#20619). Both boxes post the text as typed; a percentage reads a comma as the decimal point.
- Products › Modify Selected reads its value with `pg_products_mass_price_value()` (`handle_products_bulk.php`): methods 1-2 by the amount path above, 3-4 by the percent path; its box is a money-masked text field (`pg_money_mask_attributes()`).

## Why must no writer store a negative price?
- A negative product becomes a negative order line. Paraşüt refuses such a line outright: unit price, VAT and discount must be zero or more. The checkout taxes it alone while the ERP groups it, and an ERP return of it refunds too much (erp/erp-negative-price-lines.md).
- The other writers refuse or strip a minus sign: the product form (`pg_pb_price_to_cents()`), the API ("price cannot be negative"), variant price rules (floor at 0), the CSV import (product-import-prices.md). Prices stored before stay as they are.

## Which tests cover it?
- `tests/bulk_price_change_test.php` (the helper, and the screen's refusal of a value that is no amount).
- `tests/explorer_handle_products_bulk_test.php` (`pg_explorer_bulk_price_value()`), `tests/locale_amount_inputs_test.php` (Modify Selected) and `tests/explorer_handle_catalog_edit_test.php` (the quick price, grouped amounts).
