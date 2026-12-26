---
name: erp-fine-unit-price-model
description: The ERP unit price and stock cost finer than a hundredth (0.085, 0.0085): the five *_fine columns, the functions that read, store, multiply and write such a price, and their script twins
---

## How is a price such as 0.085 kept?
- In two columns. The old one (`unit_price`, `price`, `avg_cost`, `last_cost`, `unit_cost`) holds the price rounded to hundredths, half away from zero (9). The one named after it with `_fine` holds the whole price in millionths (85000), or 0 when the price has no more than two decimals.
- Step 11.0.397 (`release/columns-ahead-schema-batch.md`); no row is filled, an older row reads as before.
- "Finer than a hundredth" means hundredths of the main unit in every currency: 1.255 dinars and 0.085 yen are finer, 0.50 yen is not.
- Readers: the list of hours (`erp-hours-list.md`), an account's own price (`erp-fine-account-price.md`).

## What does the code pass around?
- The exact price is a decimal text: "0.085", "1250", "-0.005", "0"; a point, no grouping, no zeros at the end. Not millionths: a line may cost up to ERP_MAX_LINE_AMOUNT, which is past an integer in millionths, and a text needs no float and no 64-bit integer.

## Which function does what? (`includes/erp/money.php`)
- `ERP_PRICE_DECIMALS`: the most decimals a person types (4). `ERP_MAX_FINE_PRICE`: a price with more than two stays below it, or the fine column overflows.
- `erp_price_typed($typed)`: the typed box as an exact price; null when it is no figure or has too many decimals. Never rounds.
- `erp_price_decimal($value)`: the same for a machine's figure (the API, JSON, a file), where "1.085" is never 1085.
- `erp_price_decimals_refusal(…, ERP_PRICE_DECIMALS)`: the sentence for a fifth decimal; without the last argument the limit is two, as before.
- `erp_price_pair($price)`: `array('price' => hundredths, 'fine' => millionths or 0)`, what the two columns get. Six decimals at most, so a worked-out cost is rounded to six first (FP4).
- `erp_price_exact($row, 'unit_price')`: a row's exact price. No other code reads the pair.
- `erp_price_is_fine($price)`: finer than a hundredth.
- `erp_price_line_total($price, $quantity)`: hundredths, rounded once; the caller takes it to the currency's step (`pg_round_to_step()`).
- `erp_price_fits($price, $quantity)`: `erp_line_amount_fits()` for an exact price; ask it before the pair is stored.
- `erp_price_text($price, $currency)`: the figure; `erp_price_out($price, $currency)`: with the currency's sign; `erp_price_input($price, $currency)`: for a box.
- Script twins in `erp_invoice_editor.js`: `typedPrice()`, `priceLineTotal()`, `priceText()`, `priceInput()`; `pgTypedFigure()` in `pg_typed_amount.js` is `pg_amount_typed_figure()`.

## What if the two columns do not agree?
- The old one wins. Every writer fills it, and one that does not know the fine column changes it alone, so a fine price that does not round to it is out of date.
- A writer that changes the old column must write both. A change that rounds to the same hundredth is not seen: the move to another base currency converts an account price's pair (`base_move_catalogue.php`); `base_move_erp.php` has to convert the others before anything fills them.

## What does a screen have to know?
- 1.085 in a box is read by the site's decimal mark (`pg_amount_typed_figure()`): 1.085 where a point is written, 1,085 where a comma is. `erp_kurus()` takes it for 1,085.00 everywhere. So a box is filled with `erp_price_input()` / `priceInput()`, never with the exact price itself.
- A currency without decimals still refuses a fraction (`pg_money_fraction_refusal()`): the caller asks it, the model does not.
- The columns are missing until a site's update has run: a row without the fine key reads as its old column; a writer asks `pg_schema_has()` first.

Tests: `tests/erp_fine_price_test.php`; the step in `tests/approved_columns_steps_test.php`.

Related: docs/memory/erp/erp-price-more-than-two-decimals.md, docs/memory/erp/erp-money-and-currency.md, docs/memory/workflow/decisions-made-schema-114.md
