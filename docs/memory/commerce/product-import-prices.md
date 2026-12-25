---
name: product-import-prices
description: Product import price cells (price, extra shipping, compare-at): one reader for spreadsheet numbers and typed figures; a row that is not an amount is named (#749, PR #1262)
---

## Which reader takes a price cell?
- `pg_products_import_price_cents()` for `price`, `extra_shipping_cost` and `compare_at_price`, in minor units, or `null` when refused; `pg_products_import_price_read()` adds why (`product-import-row-refusals.md`).
- A bare number as a spreadsheet stores it (`^\d+(\.\d+)?` with an optional exponent: `1499.99`, `1799.988` from `=B2*1,2`, Excel's 17-digit `1799.9879999999998`, `1E+3`; a .xlsx `<v>` or .ods value) is read as that number. `pg_products_import_row_prices()` leaves the row out for a third decimal other than 0 (#20619, [[typed-price-one-reading]]).
- Anything else is typed text: a currency symbol or code before or after (`₺15,00`, `15,00 TL`), spaces or apostrophes grouping digits, a decimal comma. The figure follows the product screen's rule, `pg_pb_price_figure()` (the figure behind `pg_pb_price_to_cents()`): `12,50` is 1250, `1.234,56` 123456; `1,234` and `1.234 TL` are the site's decimal mark to tell.
- A CSV file whose prices show a decimal comma and no decimal point (`pg_products_import_comma_prices()`, read once before the rows; #20072) groups its thousands with a dot: `1.234` beside `59,90` is 1234. Before, it was stored as 1.23 without a word.
- In every other file a bare figure with only a dot is a decimal point even with three digits (`1.234` is refused): a stored number looks so, and it was the old rule. Dot-grouped thousands need a decimal comma (`1.234,00`) or a symbol or code.
- `null`: words or other characters (`12/50`), a minus sign, no digit (not an amount); more than 15 digits or above the INT top 2147483647 (too large). The top is checked on the float before the int cast: on 32-bit PHP the cast wraps `25.000.000,00` to a negative figure.

## Where do the readers live?
- The three `pg_products_import_*` readers below end `includes/fn/ecommerce.php` (moved from `import_products_f.php`, PR #1349; older spreadsheet readers stay there). `pg_pb_price_figure()` is in `product_builder.php`, not loaded by `functions.php`: a caller requires it.

## How does a row get its amounts?
- `pg_products_import_row_prices($row, $positions)` reads the row's money cells before the database is touched: `array('prices' => column => cents, 'refused' => bool)`. An empty cell (or spaces) is left out, as is a compare-at cell starting with `-`.
- A function because `import_products.php` keeps each header column's position in a script variable `${column}_key`: a loop there with `$price_key` overwrote the price column's position, so a row whose last money cell was empty (any export without a compare-at price) lost its price. No script variable there may end in `_key`.

## What happens to a row whose cell is not an amount?
- The whole row is left out (not created, not updated) and named in an error on the product list after the import ("…is not an amount: …"; a too-large one has its own list, `product-import-row-refusals.md`), up to 50, as `number (name)`, e.g. `4 (KALEM-01)`. The number counts rows the importer reads (header 1; a spreadsheet's empty rows are skipped), so the name finds the row. The name is HTML-escaped. The rest of the file is imported.
- An empty cell leaves the column as it is. A compare-at price starting with `-` leaves the stored one alone; `0` takes it off; the amount is judged by `pg_compare_at_price_value()` (product-compare-at-price.md).

## What was wrong before? (#749, PR #1262)
- `price` and `extra_shipping_cost` were `str_replace(',', '', $v) * 100`: `12,50` became 125000, and `₺15,00` stopped the import with a TypeError (PHP 8) after earlier rows were written.
- `compare_at_price` went through `pg_pb_compare_at_price_from_input()`, so a stored `1799.988` read as thousands (179998800) and the 17-digit form was skipped.

## How is it checked?
- `tests/import_products_test.php`: price cents incl. the 32-bit top, row prices with the export header, row value, where the readers live.
