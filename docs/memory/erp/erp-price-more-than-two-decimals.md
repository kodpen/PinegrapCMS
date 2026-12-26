---
name: erp-price-more-than-two-decimals
description: A price such as 0.085 in the ERP: refused by name at the hourly rate, taken on a document's line and as an account's price, how erp_kurus() reads it, and how to price by the 100 or the 1,000
---

## What happens to a price of 0.085?
- A line of an invoice, quote or purchase document takes it (`erp-fine-unit-price-lines.md`), and so does an account's own price (`erp-fine-account-price.md`): up to four decimals.
- The hourly rate of a channel's "Time spent" (`ws_task_time_rates.php`) refuses it: `erp_price_decimals_refusal()` (`includes/erp/money.php`).
- A line refuses a fifth decimal and adds "Enter the price of 100 or 1,000 and divide the quantity by it.": 8,430 pieces at 0.00851 are 84.3 at 0.851, with "100 pieces" in the description.

## What did it do before?
- `erp_kurus()` took any lone mark with three digits behind it for thousands: 0.085 was saved as 85.00, and 8,430 words became a quote of 716,550.00 net. An hourly rate of 42.505 billed 42,505.00 an hour.

## How does erp_kurus() read three or more digits behind the last mark?
- One to three digits that do not start with a zero, one mark, three digits (1.085, 12.345): thousands, in every currency but the seven counted in thousandths. Such a price is not refused, also where the site writes a decimal point.
- Repeated marks (1,234,567) group. Anything else (0.085, 12.3456, 1234.567, 1.234,567) has decimals: `erp_amount_long_fraction()`, then `pg_amount_typed_figure()`. Only the first two are kept, so a new door for a price asks the refusal first.
- Twins: the readers in `add_erp_expense.php` and `add_erp_transfer.php`.

## What is not covered?
- The API's account prices take whole minor units.

Tests: `tests/erp_unit_price_decimals_test.php`.

Related: docs/memory/erp/erp-fine-unit-price-lines.md, docs/memory/erp/erp-fine-unit-price-model.md, docs/memory/erp/erp-number-input-and-display.md, docs/memory/commerce/three-decimal-currencies.md
