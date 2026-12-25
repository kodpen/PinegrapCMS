---
name: erp-price-more-than-two-decimals
description: A price such as 0.085 a word in the ERP: refused by name at the line's unit price, the account price and the hourly rate, how erp_kurus() reads it, and how to price by the 100 or the 1,000
---

## What happens to a unit price of 0.085?
- It is refused: "Line 1: unit price: 0.085 has more than two decimals. Enter the price of 100 or 1,000 and divide the quantity by it." A price is a whole number of minor units (`erp_invoice_items.unit_price`, `products.price`, `erp_account_prices.price`), so the third decimal has nowhere to go.
- The way today: 8,430 words at 0.085 are 84.3 at 8.50, with "100 words" in the line's description; the quantity keeps four places. The unit list has no hundred or thousand.
- `erp_price_decimals_refusal()` (`includes/erp/money.php`) is asked by the lines of an invoice, quote and purchase order (`erp_invoice_form_read()`), by an account's own price (`erp_account_price_terms_read()`) and by the hourly rate of a channel's "Time spent" (`ws_task_time_invoice()`).
- The editor leaves such a line without a total (`priceTooFine()`).

## What did it do before?
- `erp_kurus()` took any lone mark with three digits behind it for thousands: 0.085 was saved as 85.00, and 8,430 words became a quote of 716,550.00 net. An hourly rate of 42.505 billed 42,505.00 an hour.

## How does erp_kurus() read three or more digits behind the last mark?
- One to three digits that do not start with a zero, one mark, three digits (1.085, 12.345): thousands, in every currency but the seven counted in thousandths. Such a price is not refused, also where the site writes a decimal point.
- Repeated marks (1,234,567) group. Anything else (0.085, 12.3456, 1234.567, 1.234,567) has decimals: `erp_amount_long_fraction()`, then `pg_amount_typed_figure()`. Only the first two are kept, so a new door for a price asks the refusal first.
- Twins: `longFraction()` in `erp_invoice_editor.js`, the readers in `add_erp_expense.php` and `add_erp_transfer.php`.

## What is not covered?
- `/price` in the Workspace reads 0.085 as 85.00 and shows it before it writes; `tests/three_decimal_currencies_test.php` holds that reading.
- A product's Unit Price box (`pg_pb_price_to_cents()`) still reads 0.085 as 85.00. The API takes whole minor units.

## Will the ERP take 0.085 as a price?
- The columns and functions for it are there, no screen uses them yet: `erp-fine-unit-price-model.md`.

Tests: `tests/erp_unit_price_decimals_test.php`.

Related: docs/memory/erp/erp-number-input-and-display.md, docs/memory/commerce/three-decimal-currencies.md
